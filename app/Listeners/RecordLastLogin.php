<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Admin\Impersonation;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * users.last_login_at / last_login_ip for the super-admin panel. A super
 * admin switching into (or back from) a user's account is not a login.
 */
class RecordLastLogin
{
    public function __construct(protected Impersonation $impersonation, protected Request $request) {}

    public function handle(Login $event): void
    {
        if ($this->impersonation->switching || ! $event->user instanceof User) {
            return;
        }

        User::query()->whereKey($event->user->getAuthIdentifier())->update([
            'last_login_at' => now(),
            'last_login_ip' => $this->request->ip(),
        ]);
    }
}
