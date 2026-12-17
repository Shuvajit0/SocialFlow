<?php

namespace App\Http\Controllers;

use App\Enums\WorkspaceRole;
use App\Http\Presenters\AiPresenter;
use App\Models\BrandExample;
use App\Models\BrandProfile;
use App\Models\Channel;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Agent\AgentKillSwitch;
use App\Services\Agent\AgentLimits;
use App\Services\Agent\BrandExamples;
use App\Services\Plans\PlanLimits;
use App\Services\Reports\ReportPeriods;
use App\Support\AiSettings;
use App\Support\ApprovalSettings;
use App\Support\CurrentWorkspace;
use App\Support\ReportBranding;
use App\Support\ReportSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Workspace settings (owners and admins): the approval workflow, the brand
 * profile and AI features, and reports (PDF logo; the scheduled report email
 * on Pro / Agency).
 */
class WorkspaceSettingsController extends Controller
{
    public function edit(Request $request, PlanLimits $limits, AiPresenter $ai, AgentKillSwitch $killSwitch): Response
    {
        $workspace = $this->workspace();
        Gate::authorize('manageSettings', $workspace);

        $schedule = ReportSchedule::fromWorkspace($workspace);
        $ownerTimezone = $workspace->owner?->timezone ?: 'UTC';

        return Inertia::render('workspace-settings/index', [
            // Transfer / delete: the billing owner only (WorkspacePolicy::deleteWorkspace).
            'danger' => $workspace->isBillingOwner($request->user()) ? [
                'name' => $workspace->name,
                'candidates' => $workspace->users()
                    ->wherePivotIn('role', [WorkspaceRole::Owner->value, WorkspaceRole::Admin->value])
                    ->where('users.id', '!=', $workspace->owner_id)
                    ->orderBy('name')
                    ->get(['users.id', 'users.name', 'users.email'])
                    ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->pivot->role->value])
                    ->values(),
            ] : null,
            'approval' => ApprovalSettings::fromWorkspace($workspace)->toArray(),
            'channels' => Channel::query()->orderBy('name')->get(['id', 'provider', 'name']),
            'brand' => (BrandProfile::query()->first() ?? new BrandProfile)->toFormArray(),
            'ai' => AiSettings::fromWorkspace($workspace)->toArray(),
            'plan' => $ai->settings($request->user(), $workspace),
            'agent' => [
                'enabled' => $limits->agentEnabled($workspace),
                'paused' => $workspace->agent_paused,
                'globally_disabled' => $killSwitch->globallyDisabled(),
                'daily_cap' => $workspace->agent_daily_cap,
                'max_daily_cap' => AgentLimits::MAX_POSTS_PER_DAY,
            ],
            'brandExamples' => BrandExample::query()
                ->orderBy('channel_id')
                ->orderByDesc('engagement_rate')
                ->orderBy('id')
                ->get()
                ->map(fn (BrandExample $e) => [
                    'id' => $e->id,
                    'channel_id' => $e->channel_id,
                    'text' => $e->content_snapshot,
                    'engagement_rate' => $e->engagement_rate,
                    'source' => $e->source,
                    'excluded' => $e->excluded,
                ])->values(),
            'brandExampleLimits' => ['per_channel' => BrandExamples::PER_CHANNEL, 'manual' => BrandExamples::MAX_MANUAL],
            'reports' => [
                'schedule' => [
                    ...$schedule->toArray(),
                    'week_starts_on' => ReportPeriods::weekStartFor($schedule, $ownerTimezone),
                ],
                'allowed' => $limits->scheduledReports($workspace),
                'upgrade_message' => $limits->scheduledReports($workspace) ? null : $limits->scheduledReportsMessage(),
                'owner_timezone' => $ownerTimezone,
                'send_hour' => (int) config('reports.schedule.send_hour', 9),
                'members' => $workspace->users()->orderBy('name')->get(['users.id', 'users.name', 'users.email'])
                    ->map(fn (User $u) => [
                        'id' => $u->id,
                        'name' => $u->name,
                        'email' => $u->email,
                        'role' => $u->pivot->role->value,
                        'client' => $u->pivot->role === WorkspaceRole::Client,
                    ])->values(),
                'logo_url' => ReportBranding::logoDataUri($workspace),
            ],
        ]);
    }

    /**
     * Brand profile for AI prompts: voice, audience, do / don't.
     */
    public function updateBrand(Request $request): RedirectResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('manageSettings', $workspace);

        $max = (int) config('assistant.limits.brand_field', 2000);
        $data = $request->validate([
            'voice' => ['nullable', 'string', "max:{$max}"],
            'audience' => ['nullable', 'string', "max:{$max}"],
            'do_dont' => ['nullable', 'string', "max:{$max}"],
        ]);

        // Scoped + unique per workspace: one row, created on first save.
        $profile = BrandProfile::query()->firstOrNew();
        $profile->fill(array_map(fn ($v) => blank($v) ? null : trim((string) $v), $data));
        $profile->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Brand profile saved.']);

        return back();
    }

    /**
     * AI features on / off for the workspace.
     */
    public function updateAi(Request $request): RedirectResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('manageSettings', $workspace);

        $data = $request->validate(['enabled' => ['required', 'boolean']]);

        DB::transaction(function () use ($workspace, $data): void {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            (new AiSettings(enabled: (bool) $data['enabled']))->saveTo($locked);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $data['enabled'] ? 'AI features turned on.' : 'AI features turned off.']);

        return back();
    }

    /**
     * The scheduled report email: frequency, week start, recipients (members
     * only: user ids of this workspace, never free-form addresses).
     */
    public function updateReports(Request $request, PlanLimits $limits): RedirectResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('manageSettings', $workspace);

        $data = $request->validate([
            'frequency' => ['required', Rule::in(ReportSchedule::FREQUENCIES)],
            'week_starts_on' => ['nullable', Rule::in(ReportSchedule::WEEK_STARTS)],
            'recipient_ids' => ['present', 'array', 'max:500'],
            // Rule::exists bypasses Eloquent scopes: constrain the workspace explicitly.
            'recipient_ids.*' => ['integer', 'distinct', Rule::exists('workspace_user', 'user_id')->where('workspace_id', $workspace->id)],
        ]);

        if ($data['frequency'] !== 'off' && ! $limits->scheduledReports($workspace)) {
            throw ValidationException::withMessages(['frequency' => $limits->scheduledReportsMessage()]);
        }

        if ($data['frequency'] !== 'off' && $data['recipient_ids'] === []) {
            throw ValidationException::withMessages(['recipient_ids' => 'Choose at least one member to send the report to.']);
        }

        DB::transaction(function () use ($workspace, $data): void {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);

            (new ReportSchedule(
                frequency: $data['frequency'],
                weekStartsOn: $data['week_starts_on'] ?? null,
                recipientIds: array_values(array_map('intval', $data['recipient_ids'])),
            ))->saveTo($locked);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Report settings saved.']);

        return back();
    }

    /**
     * The logo on PDF reports (PNG / JPEG, ≤ 1 MB), on the media disk.
     */
    public function storeLogo(Request $request): RedirectResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('manageSettings', $workspace);

        $request->validate([
            'logo' => ['required', 'file', 'image', 'mimetypes:image/png,image/jpeg', 'max:1024', 'dimensions:max_width=2000,max_height=2000'],
        ]);

        $file = $request->file('logo');
        $mime = (string) $file->getMimeType();
        abort_unless(in_array($mime, ReportBranding::MIMES, true), 422);

        $disk = (string) config('media.disk', 'local');
        $path = $file->storeAs("workspaces/{$workspace->id}/branding", Str::uuid().($mime === 'image/png' ? '.png' : '.jpg'), $disk);

        $old = DB::transaction(function () use ($workspace, $disk, $path, $mime): ?array {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            $old = ReportBranding::logo($locked);
            ReportBranding::saveLogo($locked, ['disk' => $disk, 'path' => (string) $path, 'mime' => $mime]);

            return $old;
        });

        if ($old !== null) {
            Storage::disk($old['disk'])->delete($old['path']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Logo saved.']);

        return back();
    }

    public function destroyLogo(): RedirectResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('manageSettings', $workspace);

        $old = DB::transaction(function () use ($workspace): ?array {
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);
            $old = ReportBranding::logo($locked);
            ReportBranding::saveLogo($locked, null);

            return $old;
        });

        if ($old !== null) {
            Storage::disk($old['disk'])->delete($old['path']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Logo removed.']);

        return back();
    }

    public function update(Request $request): RedirectResponse
    {
        $workspace = $this->workspace();
        Gate::authorize('manageSettings', $workspace);

        $data = $request->validate([
            'required' => ['required', 'boolean'],
            'channel_ids' => ['present', 'array', 'max:200'],
            // Rule::exists bypasses the Eloquent scope: constrain the workspace explicitly.
            'channel_ids.*' => ['integer', 'distinct', Rule::exists('channels', 'id')->where('workspace_id', $workspace->id)],
            'admins_bypass' => ['required', 'boolean'],
            'allow_self_approval' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($workspace, $data): void {
            // Other keys in `settings` may change concurrently: merge under a lock.
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);

            (new ApprovalSettings(
                required: (bool) $data['required'],
                channelIds: array_values(array_map('intval', $data['channel_ids'])),
                adminsBypass: (bool) $data['admins_bypass'],
                allowSelfApproval: (bool) $data['allow_self_approval'],
            ))->saveTo($locked);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Workspace settings saved.']);

        return back();
    }

    protected function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
}
