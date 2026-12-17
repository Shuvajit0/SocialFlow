<?php

namespace App\Services\Privacy;

use App\Models\AgentRun;
use App\Models\AiCreditLedgerEntry;
use App\Models\Approval;
use App\Models\DataExport;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Builds a user's "download your data" zip (GDPR access / portability):
 * their personal data as JSON, nothing of other people and no secrets.
 *
 * - profile.json: account, settings, notification preferences, 2FA on/off.
 * - workspaces.json: memberships and roles.
 * - posts.json: posts they wrote, with each channel's status / URL.
 * - comments.json, approvals.json: what they wrote or decided.
 * - media.json: files they uploaded (metadata + a temporary download link).
 * - agent_runs.json, ai_usage.json: agent goals they set, AI credit use.
 * - notifications.json: their bell.
 *
 * Never: tokens, passwords, 2FA secrets, other members' data.
 */
class DataExporter
{
    public function build(DataExport $export): void
    {
        $user = User::findOrFail($export->user_id);
        $tmp = tempnam(sys_get_temp_dir(), 'export');

        try {
            $zip = new ZipArchive;

            if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the zip.');
            }

            foreach ($this->sections($user, $export) as $name => $data) {
                $zip->addFromString($name.'.json', (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }

            $zip->addFromString('README.txt', $this->readme());
            $zip->close();

            $disk = (string) config('media.disk');
            $path = 'exports/'.$user->id.'/'.$export->uuid.'.zip';
            $stream = fopen($tmp, 'rb');
            Storage::disk($disk)->put($path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }

            $export->forceFill([
                'status' => DataExport::READY,
                'disk' => $disk,
                'path' => $path,
                'size' => filesize($tmp) ?: null,
            ])->save();
        } catch (Throwable $e) {
            $export->forceFill(['status' => DataExport::FAILED])->save();

            throw $e;
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function sections(User $user, DataExport $export): array
    {
        $workspaceIds = $user->workspaces()->pluck('workspaces.id')->all();
        $mine = fn (Builder $q, string $column) => $q->where($column, $user->id)->whereIn('workspace_id', $workspaceIds);

        return [
            'profile' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'timezone' => $user->timezone,
                'notification_preferences' => $user->notification_preferences,
                'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                'passkeys' => DB::table('passkeys')->where('user_id', $user->id)->count(),
                'created_at' => $user->created_at?->toIso8601String(),
                'exported_at' => now()->toIso8601String(),
            ],
            'workspaces' => $user->workspaces()->orderBy('name')->get()->map(fn ($w) => [
                'id' => $w->id,
                'name' => $w->name,
                'role' => $w->pivot->role?->value ?? $w->pivot->role,
                'billing_owner' => $w->owner_id === $user->id,
                'joined_at' => $w->pivot->created_at?->toIso8601String(),
            ])->all(),
            'posts' => $mine(Post::acrossWorkspaces(), 'author_id')
                ->with(['targets' => fn ($q) => $q->acrossWorkspaces()->with(['channel' => fn ($c) => $c->acrossWorkspaces()])])
                ->orderBy('id')->get()
                ->map(fn (Post $p) => [
                    'id' => $p->id,
                    'workspace_id' => $p->workspace_id,
                    'content' => $p->content,
                    'status' => $p->status->value,
                    'scheduled_at' => $p->scheduled_at?->toIso8601String(),
                    'timezone' => $p->timezone,
                    'source' => $p->source->value,
                    'created_at' => $p->created_at?->toIso8601String(),
                    'targets' => $p->targets->map(fn ($t) => [
                        'channel' => $t->channel?->name,
                        'platform' => $t->channel?->provider->value,
                        'override_content' => $t->override_content,
                        'status' => $t->status->value,
                        'url' => $t->url,
                        'published_at' => $t->published_at?->toIso8601String(),
                    ])->values()->all(),
                ])->all(),
            'comments' => $mine(PostComment::acrossWorkspaces(), 'user_id')->orderBy('id')->get()
                ->map(fn (PostComment $c) => [
                    'post_id' => $c->post_id,
                    'workspace_id' => $c->workspace_id,
                    'body' => $c->body,
                    'created_at' => $c->created_at?->toIso8601String(),
                ])->all(),
            'approvals' => $mine(Approval::acrossWorkspaces(), 'user_id')->orderBy('id')->get()
                ->map(fn (Approval $a) => [
                    'post_id' => $a->post_id,
                    'workspace_id' => $a->workspace_id,
                    'action' => $a->action->value,
                    'comment' => $a->comment,
                    'created_at' => $a->created_at?->toIso8601String(),
                ])->all(),
            'media' => $mine(Media::acrossWorkspaces(), 'uploaded_by')->orderBy('id')->get()
                ->map(fn (Media $m) => [
                    'id' => $m->id,
                    'workspace_id' => $m->workspace_id,
                    'file_name' => $m->original_name,
                    'mime' => $m->mime,
                    'size' => $m->size,
                    'width' => $m->width,
                    'height' => $m->height,
                    'duration' => $m->duration,
                    'uploaded_at' => $m->created_at?->toIso8601String(),
                    'download_url' => $this->temporaryUrl($m, $export),
                ])->all(),
            'agent_runs' => $mine(AgentRun::acrossWorkspaces(), 'user_id')->orderBy('id')->get()
                ->map(fn (AgentRun $r) => [
                    'workspace_id' => $r->workspace_id,
                    'goal' => $r->goal,
                    'requested_posts' => $r->requested_posts,
                    'status' => $r->status->value,
                    'credits_used' => $r->credits_used,
                    'created_at' => $r->created_at?->toIso8601String(),
                ])->all(),
            'ai_usage' => $mine(AiCreditLedgerEntry::acrossWorkspaces(), 'user_id')->orderBy('id')->get()
                ->map(fn (AiCreditLedgerEntry $e) => [
                    'workspace_id' => $e->workspace_id,
                    'type' => $e->type,
                    'action' => $e->action,
                    'status' => $e->status,
                    'credits' => $e->credits,
                    'provider' => $e->provider,
                    'model' => $e->model,
                    'created_at' => $e->created_at?->toIso8601String(),
                ])->all(),
            'notifications' => $user->notifications()->latest()->limit(1000)->get()
                ->map(fn ($n) => [
                    'title' => $n->data['title'] ?? null,
                    'body' => $n->data['body'] ?? null,
                    'workspace' => $n->data['workspace_name'] ?? null,
                    'read_at' => $n->read_at?->toIso8601String(),
                    'created_at' => $n->created_at?->toIso8601String(),
                ])->all(),
        ];
    }

    protected function temporaryUrl(Media $media, DataExport $export): ?string
    {
        if ($media->trashed()) {
            return null;
        }

        try {
            $disk = Storage::disk($media->disk);

            return $disk->providesTemporaryUrls()
                ? $disk->temporaryUrl($media->path, $export->expires_at ?? now()->addDays(7))
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function readme(): string
    {
        return implode("\n", [
            config('app.name').' data export',
            '',
            'Each .json file is one part of your personal data. Media download links expire with this export.',
            'Access tokens, passwords and two-factor secrets are never exported.',
            'Questions: see '.route('legal.privacy').'.',
            '',
        ]);
    }
}
