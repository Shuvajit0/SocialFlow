<?php

use App\Enums\PostStatus;
use App\Enums\ReportKind;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Jobs\SendScheduledReport;
use App\Models\Report;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\ScheduledReportNotification;
use App\Services\Analytics\AnalyticsDashboard;
use App\Services\Reports\Pdf\FakePdfRenderer;
use App\Services\Reports\ReportPeriods;
use App\Services\Workspaces\WorkspaceMembers;
use App\Support\CurrentWorkspace;
use App\Support\ReportSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    config(['media.disk' => 'local']);
    Notification::fake();

    $this->owner = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Dhaka']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->update(['plan' => 'agency', 'name' => 'Dhaka Bakes']);
    $this->channel = channelIn($this->workspace, SocialProvider::Facebook);
    $this->client = memberOf($this->workspace, WorkspaceRole::Client);
    $this->editor = memberOf($this->workspace, WorkspaceRole::Editor);
});

function scheduleReports(Workspace $workspace, string $frequency, array $recipients, ?string $weekStart = null): void
{
    (new ReportSchedule($frequency, $weekStart, array_map(fn (User $u) => $u->id, $recipients)))->saveTo($workspace->fresh());
}

/** Local time in the owner's timezone (Asia/Dhaka, UTC+6). */
function atDhaka(string $local): void
{
    test()->travelTo(CarbonImmutable::parse($local, 'Asia/Dhaka'));
}

function runDispatch(): void
{
    test()->artisan('reports:dispatch-due')->assertSuccessful();
}

it('derives the first day of the week from the owner\'s timezone', function (string $tz, string $day) {
    expect(ReportPeriods::defaultWeekStart($tz))->toBe($day);
})->with([
    ['America/New_York', 'sunday'],
    ['America/Sao_Paulo', 'sunday'],
    ['Europe/Berlin', 'monday'],
    ['Europe/London', 'monday'],
    ['Asia/Tehran', 'saturday'],
    ['Asia/Riyadh', 'sunday'],
    ['Asia/Dhaka', 'sunday'],
    ['Asia/Kathmandu', 'monday'],
    ['Australia/Sydney', 'monday'],
    ['UTC', 'monday'],
    ['Mars/Olympus', 'monday'],
]);

it('sends a weekly report at 9 AM on the chosen first day, covering the 7 days before', function (string $weekStart, string $sendDay, string $periodStart) {
    scheduleReports($this->workspace, 'weekly', [$this->owner], $weekStart);

    // The day before, and 08:59 on the day: nothing.
    atDhaka(CarbonImmutable::parse($sendDay)->subDay()->format('Y-m-d').' 09:30');
    runDispatch();
    atDhaka("{$sendDay} 08:59");
    runDispatch();
    expect(Report::acrossWorkspaces()->count())->toBe(0);

    atDhaka("{$sendDay} 09:00");
    runDispatch();

    $report = Report::acrossWorkspaces()->sole();
    expect($report->kind)->toBe(ReportKind::Scheduled)
        ->and($report->period_key)->toBe("weekly:{$periodStart}")
        ->and($report->period_start->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'))->toBe("{$periodStart} 00:00")
        ->and($report->period_end->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'))->toBe("{$sendDay} 00:00")
        ->and($report->dateRange()->localDates())->toHaveCount(7);

    Notification::assertSentToTimes($this->owner, ScheduledReportNotification::class, 1);
})->with([
    'saturday' => ['saturday', '2026-12-12', '2026-12-05'],
    'sunday' => ['sunday', '2026-12-13', '2026-12-06'],
    'monday' => ['monday', '2026-12-14', '2026-12-07'],
]);

it('uses the timezone default when no week start is chosen', function () {
    // Asia/Dhaka → Sunday.
    scheduleReports($this->workspace, 'weekly', [$this->owner]);

    atDhaka('2026-12-14 09:00'); // Monday
    runDispatch();
    expect(Report::acrossWorkspaces()->count())->toBe(0);

    atDhaka('2026-12-13 10:00'); // Sunday
    runDispatch();
    expect(Report::acrossWorkspaces()->sole()->period_key)->toBe('weekly:2026-12-06');
});

it('does not send an old period once its grace time has passed', function () {
    scheduleReports($this->workspace, 'weekly', [$this->owner], 'monday');

    // Turned on mid-week: last Monday's report is not sent any more.
    atDhaka('2026-12-16 12:00');
    runDispatch();

    expect(Report::acrossWorkspaces()->count())->toBe(0);
});

it('sends a monthly report on the 1st covering the previous month, compared with the month before', function () {
    scheduleReports($this->workspace, 'monthly', [$this->owner]);

    atDhaka('2027-01-01 08:45');
    runDispatch();
    expect(Report::acrossWorkspaces()->count())->toBe(0);

    atDhaka('2027-01-01 09:15');
    runDispatch();

    $report = Report::acrossWorkspaces()->sole();
    $range = $report->dateRange()->toArray();

    expect($report->period_key)->toBe('monthly:2026-12')
        ->and($range['start'])->toBe('2026-12-01')
        ->and($range['end'])->toBe('2026-12-31')
        ->and($range['previous_start'])->toBe('2026-11-01')
        ->and($range['previous_end'])->toBe('2026-11-30');
});

it('sends each period once, however often the scheduler runs', function () {
    scheduleReports($this->workspace, 'weekly', [$this->owner, $this->client], 'monday');
    atDhaka('2026-12-14 09:00');

    runDispatch();
    runDispatch();
    atDhaka('2026-12-14 09:15');
    runDispatch();

    expect(Report::acrossWorkspaces()->count())->toBe(1);
    Notification::assertSentToTimes($this->owner, ScheduledReportNotification::class, 1);
    Notification::assertSentToTimes($this->client, ScheduledReportNotification::class, 1);

    // A retried send job doesn't mail anyone again.
    (new SendScheduledReport(Report::acrossWorkspaces()->sole()->id))->handle(app(CurrentWorkspace::class), app(AnalyticsDashboard::class));
    Notification::assertSentToTimes($this->owner, ScheduledReportNotification::class, 1);
    expect(DB::table('report_deliveries')->count())->toBe(2);

    // A duplicate insert of the same period is refused by the database.
    expect(fn () => DB::table('reports')->insert([
        'workspace_id' => $this->workspace->id, 'kind' => 'scheduled', 'period_key' => 'weekly:2026-12-07',
        'period_start' => now(), 'period_end' => now(), 'as_of' => now(), 'timezone' => 'UTC', 'status' => 'pending',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('skips a recipient who is no longer a member', function () {
    scheduleReports($this->workspace, 'weekly', [$this->owner, $this->editor], 'monday');

    // Detached without the usual cleanup: sending re-checks membership.
    $this->workspace->users()->detach($this->editor->id);

    atDhaka('2026-12-14 09:00');
    runDispatch();

    Notification::assertSentToTimes($this->owner, ScheduledReportNotification::class, 1);
    Notification::assertNotSentTo($this->editor, ScheduledReportNotification::class);
});

it('takes a removed member off the recipient list', function () {
    scheduleReports($this->workspace, 'weekly', [$this->owner, $this->editor], 'monday');

    app(WorkspaceMembers::class)->remove($this->workspace, $this->editor);

    expect(ReportSchedule::fromWorkspace($this->workspace->fresh())->recipientIds)->toBe([$this->owner->id]);
});

it('gives a client the report without drafts', function () {
    $target = publishedTarget($this->channel, '2026-12-08 04:00', postAttributes: ['content' => 'Published for the client']);
    snapshotOf($target, ['reach' => 100, 'likes' => 9], '2026-12-08 05:00');
    $draft = publishedTarget($this->channel, '2026-12-09 04:00', PostStatus::Draft, ['content' => 'Internal draft']);
    snapshotOf($draft, ['reach' => 100, 'likes' => 9], '2026-12-09 05:00');

    scheduleReports($this->workspace, 'weekly', [$this->client], 'monday');
    atDhaka('2026-12-14 09:00');
    runDispatch();

    $html = app(FakePdfRenderer::class)->lastHtml();
    expect($html)->toContain('Published for the client')->not->toContain('Internal draft');

    Notification::assertSentTo($this->client, ScheduledReportNotification::class, function (ScheduledReportNotification $n) {
        return $n->kpis['posts'] === 1 && $n->kpis['reach'] === 100;
    });
});

it('only runs on plans with scheduled reports', function (string $plan, bool $sends) {
    $this->workspace->update(['plan' => $plan]);
    scheduleReports($this->workspace, 'weekly', [$this->owner], 'monday');

    atDhaka('2026-12-14 09:00');
    runDispatch();

    expect(Report::acrossWorkspaces()->count())->toBe($sends ? 1 : 0);
})->with([
    ['free', false],
    ['starter', false],
    ['pro', true],
    ['agency', true],
]);

it('shows the upgrade message and refuses to turn it on for free and starter', function (string $plan) {
    $this->workspace->update(['plan' => $plan]);

    $this->actingAs($this->owner)->get(route('workspace-settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('reports.allowed', false)
            ->where('reports.upgrade_message', fn ($m) => str_contains($m, 'Pro and Agency')));

    $this->actingAs($this->owner)->put(route('workspace-settings.reports.update'), [
        'frequency' => 'weekly', 'week_starts_on' => 'monday', 'recipient_ids' => [$this->owner->id],
    ])->assertSessionHasErrors('frequency');

    expect(ReportSchedule::fromWorkspace($this->workspace->fresh())->enabled())->toBeFalse();
})->with(['free', 'starter']);

it('saves the schedule for members only, clients included', function () {
    $stranger = User::factory()->create();

    $this->actingAs($this->owner)->put(route('workspace-settings.reports.update'), [
        'frequency' => 'weekly', 'week_starts_on' => 'saturday', 'recipient_ids' => [$this->owner->id, $stranger->id],
    ])->assertSessionHasErrors('recipient_ids.1');

    $this->actingAs($this->owner)->put(route('workspace-settings.reports.update'), [
        'frequency' => 'weekly', 'week_starts_on' => 'saturday', 'recipient_ids' => ['boss@example.com'],
    ])->assertSessionHasErrors('recipient_ids.0');

    $this->actingAs($this->owner)->put(route('workspace-settings.reports.update'), [
        'frequency' => 'weekly', 'week_starts_on' => 'saturday', 'recipient_ids' => [$this->owner->id, $this->client->id],
    ])->assertSessionHasNoErrors();

    $schedule = ReportSchedule::fromWorkspace($this->workspace->fresh());
    expect($schedule->frequency)->toBe('weekly')
        ->and($schedule->weekStartsOn)->toBe('saturday')
        ->and($schedule->recipientIds)->toBe([$this->owner->id, $this->client->id]);

    // Editors and clients can't change it.
    $this->actingAs($this->editor)->put(route('workspace-settings.reports.update'), [
        'frequency' => 'off', 'recipient_ids' => [],
    ])->assertForbidden();
});

it('mails a summary with the manage footer, a signed download link and an unsubscribe link', function () {
    $notification = new ScheduledReportNotification($this->workspace->id, 'Dhaka Bakes', 1, 'weekly', 'Dec 7 – Dec 13, 2026',
        ['posts' => 3, 'reach' => 1234, 'impressions' => 2000, 'engagement_rate' => 0.0456], '/reports/1/download?expires=1&signature=x');

    $mail = $notification->toMail($this->owner);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('[Dhaka Bakes] Weekly analytics report')
        ->and($html)->toContain('1,234')
        ->and($html)->toContain('4.56%')
        ->and($html)->toContain(route('notifications.settings.edit'))
        ->and($html)->toContain('Stop receiving this report')
        ->and($html)->toContain('/reports/unsubscribe/'.$this->workspace->id.'/'.$this->owner->id)
        ->and($mail->callbacks)->toHaveCount(1)
        ->and($notification->via($this->owner))->toBe(['mail']);
});

it('unsubscribes through the signed link, without logging in', function () {
    scheduleReports($this->workspace, 'weekly', [$this->owner, $this->client], 'monday');
    $url = ScheduledReportNotification::unsubscribeUrl($this->workspace->id, $this->client->id);

    $this->get($url)->assertOk()->assertSee('Stop receiving this report?');
    $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();
    $this->get(route('reports.unsubscribe', ['workspace' => $this->workspace->id, 'user' => $this->client->id]))->assertForbidden();

    // One-click POST (RFC 8058): no CSRF token, signed URL.
    $this->post(URL::signedRoute('reports.unsubscribe.confirm', ['workspace' => $this->workspace->id, 'user' => $this->client->id]))
        ->assertOk()->assertSee("You're unsubscribed", false);

    expect(ReportSchedule::fromWorkspace($this->workspace->fresh())->recipientIds)->toBe([$this->owner->id]);

    atDhaka('2026-12-14 09:00');
    runDispatch();
    Notification::assertNotSentTo($this->client, ScheduledReportNotification::class);
    Notification::assertSentTo($this->owner, ScheduledReportNotification::class);
});
