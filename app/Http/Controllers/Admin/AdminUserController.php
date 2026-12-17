<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\SearchesText;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminActionRequest;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Admin\AdminActions;
use App\Services\Admin\Impersonation;
use App\Support\SuperAdmins;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminUserController extends Controller
{
    use SearchesText;

    public function __construct(protected AdminActions $actions) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));

        $users = User::query()
            ->when($q !== '', fn ($query) => $this->whereContains($query, ['email', 'name'], $q))
            ->withCount('workspaces')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (User $user) => [
                ...$this->summary($user),
                'workspaces_count' => $user->workspaces_count,
            ]);

        return Inertia::render('admin/users/index', ['users' => $users, 'q' => $q]);
    }

    public function show(User $user): Response
    {
        $workspaces = $user->workspaces()
            ->orderBy('workspaces.name')
            ->get(['workspaces.id', 'workspaces.name', 'workspaces.plan', 'workspaces.owner_id', 'workspaces.suspended_at'])
            ->map(fn (Workspace $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'plan' => $w->plan,
                'role' => $w->pivot->role->value,
                'billing_owner' => $w->owner_id === $user->id,
                'suspended' => $w->suspended_at !== null,
            ]);

        return Inertia::render('admin/users/show', [
            'user' => [
                ...$this->summary($user),
                'last_login_ip' => $user->last_login_ip,
                'suspended_reason' => $user->suspended_reason,
                'timezone' => $user->timezone,
                'is_super_admin' => SuperAdmins::listed($user),
            ],
            'workspaces' => $workspaces,
            'audit' => AdminAuditLog::query()->where('subject_type', 'user')->where('subject_id', $user->id)->latest('id')->limit(20)->get()
                ->map(fn (AdminAuditLog $log) => AdminAuditLogController::present($log)),
            'impersonationMinutes' => (int) config('admin.impersonation_minutes', 30),
        ]);
    }

    public function resendVerification(AdminActionRequest $request, User $user): RedirectResponse
    {
        $this->actions->resendVerification($request->user(), $user, $request->reason());

        return $this->done("Verification email sent to {$user->email}.");
    }

    public function suspend(AdminActionRequest $request, User $user): RedirectResponse
    {
        $this->actions->suspendUser($request->user(), $user, $request->reason());

        return $this->done("{$user->email} is suspended and logged out.");
    }

    public function unsuspend(AdminActionRequest $request, User $user): RedirectResponse
    {
        $this->actions->unsuspendUser($request->user(), $user, $request->reason());

        return $this->done("{$user->email} can log in again.");
    }

    public function destroy(AdminActionRequest $request, User $user): RedirectResponse
    {
        $email = $user->email;
        $this->actions->deleteUser($request->user(), $user, $request->reason());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Deleted {$email}."]);

        return redirect()->route('admin.users.index');
    }

    public function impersonate(AdminActionRequest $request, User $user, Impersonation $impersonation): RedirectResponse
    {
        $impersonation->start($request->user(), $user, $request->reason());

        return redirect()->route('dashboard');
    }

    /**
     * @return array<string, mixed>
     */
    protected function summary(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->email_verified_at !== null,
            'two_factor' => $user->two_factor_confirmed_at !== null,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'suspended_at' => $user->suspended_at?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }

    protected function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
