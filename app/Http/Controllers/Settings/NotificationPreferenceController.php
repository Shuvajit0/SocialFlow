<?php

namespace App\Http\Controllers\Settings;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Support\NotificationPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Email on/off per notification type. In-app notifications are always on.
 */
class NotificationPreferenceController extends Controller
{
    public function edit(Request $request): Response
    {
        $email = NotificationPreferences::emailFor($request->user());

        return Inertia::render('settings/notifications', [
            'types' => array_map(fn (NotificationType $t) => [
                'key' => $t->value,
                'label' => $t->label(),
                'email' => $email[$t->value],
            ], NotificationType::configurableCases()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['present', 'array'],
            'email.*' => ['boolean'],
        ]);

        $unknown = array_diff(array_keys($data['email']), array_column(NotificationType::configurableCases(), 'value'));
        abort_if($unknown !== [], 422, 'Unknown notification type.');

        NotificationPreferences::saveEmail($request->user(), $data['email']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Notification settings saved.']);

        return to_route('notifications.settings.edit');
    }
}
