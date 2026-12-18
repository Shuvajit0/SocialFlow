<?php

namespace App\Http\Controllers;

use App\Enums\NotificationType;
use App\Models\User;
use App\Support\NotificationPreferences;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * "Stop these emails" from an optional email (the tips email). Signed, no
 * login: GET shows a confirmation, POST (the button, or a mail client's
 * one-click List-Unsubscribe-Post) turns that email type off in the user's
 * notification preferences. Only types on the preferences page qualify.
 */
class EmailUnsubscribeController extends Controller
{
    public function show(int $user, string $type): View
    {
        $model = User::findOrFail($user);
        $kind = $this->type($type);

        return view('emails.unsubscribe', [
            'label' => $kind->label(),
            'done' => ! NotificationPreferences::wantsEmail($model, $kind),
            'action' => self::oneClickUrl($model->id, $kind),
        ]);
    }

    public function destroy(int $user, string $type): View
    {
        $kind = $this->type($type);

        DB::transaction(function () use ($user, $kind): void {
            // Other preferences may change concurrently: merge under a lock.
            $model = User::query()->lockForUpdate()->findOrFail($user);
            NotificationPreferences::saveEmail($model, [...NotificationPreferences::emailFor($model), $kind->value => false]);
        });

        return view('emails.unsubscribe', ['label' => $kind->label(), 'done' => true, 'action' => null]);
    }

    public static function url(int $userId, NotificationType $type): string
    {
        return URL::signedRoute('email.unsubscribe', ['user' => $userId, 'type' => $type->value]);
    }

    public static function oneClickUrl(int $userId, NotificationType $type): string
    {
        return URL::signedRoute('email.unsubscribe.confirm', ['user' => $userId, 'type' => $type->value]);
    }

    protected function type(string $value): NotificationType
    {
        $type = NotificationType::tryFrom($value);

        abort_if($type === null || ! $type->configurable(), 404);

        return $type;
    }
}
