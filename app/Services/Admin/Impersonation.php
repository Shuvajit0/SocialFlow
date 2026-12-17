<?php

namespace App\Services\Admin;

use App\Models\User;
use App\Support\SuperAdmins;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * "View as" a customer (docs/PLAN.md, "Super-admin panel").
 *
 * - Needs a reason; never another super admin or a suspended user.
 * - Read-only by default (ImpersonationGuard refuses every write); write mode
 *   is a separate, audited step with its own reason, for the rest of the time.
 * - Ends on its own after config('admin.impersonation_minutes').
 * - Billing, password, account / workspace deletion and transfer stay blocked
 *   even in write mode (BlockWhileImpersonating).
 * - The session is regenerated on every switch.
 */
class Impersonation
{
    public const SESSION_KEY = 'impersonation';

    /** True while this class itself logs someone in (the Login listener skips it). */
    public bool $switching = false;

    public function __construct(protected AdminAudit $audit) {}

    public function active(?Session $session = null): bool
    {
        return ($session ?? session())->has(self::SESSION_KEY.'.admin_id');
    }

    public function adminId(?Session $session = null): ?int
    {
        $id = ($session ?? session())->get(self::SESSION_KEY.'.admin_id');

        return $id === null ? null : (int) $id;
    }

    public function writeMode(?Session $session = null): bool
    {
        return (bool) ($session ?? session())->get(self::SESSION_KEY.'.write', false);
    }

    public function endsAt(?Session $session = null): ?CarbonImmutable
    {
        $started = ($session ?? session())->get(self::SESSION_KEY.'.started_at');

        return $started === null
            ? null
            : CarbonImmutable::createFromTimestamp((int) $started)->addMinutes(max(1, (int) config('admin.impersonation_minutes', 30)));
    }

    public function expired(?Session $session = null): bool
    {
        $ends = $this->endsAt($session);

        return $ends !== null && ! $ends->isFuture();
    }

    public function start(User $admin, User $target, string $reason): void
    {
        if ($target->is($admin) || SuperAdmins::listed($target)) {
            throw new HttpException(403, 'Super admins cannot be impersonated.');
        }

        if ($target->isSuspended()) {
            throw new HttpException(403, 'Unsuspend the user before viewing as them.');
        }

        DB::transaction(fn () => $this->audit->record($admin, 'user.impersonate.start', $target, $reason));

        $this->loginAs($target);

        session()->put(self::SESSION_KEY, [
            'admin_id' => $admin->id,
            'target_id' => $target->id,
            'started_at' => now()->getTimestamp(),
            'reason' => trim($reason),
            'write' => false,
        ]);
    }

    public function enableWrite(User $admin, User $target, string $reason): void
    {
        DB::transaction(fn () => $this->audit->record($admin, 'user.impersonate.write_enabled', $target, $reason, [
            'ends_at' => $this->endsAt()?->toIso8601String(),
        ]));

        session()->put(self::SESSION_KEY.'.write', true);
    }

    /**
     * Back to the admin's own account. $action: user.impersonate.stop or
     * user.impersonate.timeout. Returns the admin (null if they no longer exist).
     */
    public function stop(string $action = 'user.impersonate.stop'): ?User
    {
        $data = (array) session()->get(self::SESSION_KEY, []);
        $admin = isset($data['admin_id']) ? User::find($data['admin_id']) : null;
        $target = isset($data['target_id']) ? User::find($data['target_id']) : null;

        session()->forget(self::SESSION_KEY);

        if ($admin === null) {
            Auth::guard('web')->logout();
            session()->invalidate();
            session()->regenerateToken();

            return null;
        }

        DB::transaction(fn () => $this->audit->record(
            $admin,
            $action,
            $target,
            (string) ($data['reason'] ?? 'Impersonation ended'),
            ['minutes' => isset($data['started_at']) ? intdiv(now()->getTimestamp() - (int) $data['started_at'], 60) : null],
        ));

        $this->loginAs($admin);

        return $admin;
    }

    protected function loginAs(User $user): void
    {
        $this->switching = true;

        try {
            Auth::guard('web')->login($user);
        } finally {
            $this->switching = false;
        }

        session()->regenerate();
        session()->regenerateToken();
    }
}
