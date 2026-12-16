<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Support\ReportSchedule;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * "Stop receiving this report" from the scheduled report email. Signed, no
 * login: GET shows a confirmation, POST (the button, or a mail client's
 * one-click List-Unsubscribe-Post) removes the user from the workspace's
 * recipients.
 */
class ReportUnsubscribeController extends Controller
{
    public function show(int $workspace, int $user): View
    {
        $model = Workspace::findOrFail($workspace);

        return view('reports.unsubscribe', [
            'workspaceName' => $model->name,
            'done' => ! in_array($user, ReportSchedule::fromWorkspace($model)->recipientIds, true),
            'action' => URL::signedRoute('reports.unsubscribe.confirm', ['workspace' => $workspace, 'user' => $user]),
        ]);
    }

    public function destroy(int $workspace, int $user): View
    {
        $name = DB::transaction(function () use ($workspace, $user): string {
            // Other keys in `settings` may change concurrently: merge under a lock.
            $model = Workspace::query()->lockForUpdate()->findOrFail($workspace);
            ReportSchedule::fromWorkspace($model)->withoutRecipient($user)->saveTo($model);

            return $model->name;
        });

        return view('reports.unsubscribe', ['workspaceName' => $name, 'done' => true, 'action' => null]);
    }
}
