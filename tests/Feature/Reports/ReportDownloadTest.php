<?php

use App\Enums\ReportStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Jobs\GenerateReportPdf;
use App\Models\Report;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\ReportReadyNotification;
use App\Services\Reports\Pdf\FakePdfRenderer;
use App\Services\Reports\Pdf\PdfRenderer;
use App\Services\Reports\Pdf\PdfRenderException;
use App\Services\Workspaces\WorkspaceMembers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['media.disk' => 'local']);
    $this->travelTo(CarbonImmutable::parse('2027-03-10 06:00:00', 'UTC'));

    $this->owner = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Dhaka']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->update(['plan' => 'pro']);
    $this->channel = channelIn($this->workspace, SocialProvider::Facebook);

    // Another workspace, created before any request sets a current one.
    $this->stranger = User::factory()->withWorkspace()->create();
});

/**
 * Generate a manual report through the dashboard button (sync queue).
 */
function generateReport(User $user, array $query = ['range' => 7]): Report
{
    test()->actingAs($user)->post(route('reports.store'), $query)->assertRedirect();

    return Report::acrossWorkspaces()->latest('id')->firstOrFail();
}

it('queues the PDF on the reports queue', function () {
    Queue::fake();

    $this->actingAs($this->owner)->post(route('reports.store'), ['range' => 30, 'channel' => $this->channel->id])->assertRedirect();

    $report = Report::acrossWorkspaces()->sole();
    expect($report->status)->toBe(ReportStatus::Pending)
        ->and($report->channelId())->toBe($this->channel->id)
        ->and($report->filters['range'])->toBe(30)
        ->and($report->timezone)->toBe('Asia/Dhaka');

    Queue::assertPushedOn('reports', GenerateReportPdf::class, fn (GenerateReportPdf $job) => $job->reportId === $report->id);
});

it('stores the PDF on the media disk and notifies the requester with a signed link', function () {
    Notification::fake();
    $target = publishedTarget($this->channel, '2027-03-09 04:00', postAttributes: ['content' => 'নতুন পোস্ট']);
    snapshotOf($target, ['reach' => 100, 'likes' => 5], '2027-03-09 05:00');

    $report = generateReport($this->owner);

    expect($report->status)->toBe(ReportStatus::Ready)
        ->and($report->disk)->toBe('local')
        ->and($report->path)->toStartWith("reports/{$this->workspace->id}/")
        ->and(app(FakePdfRenderer::class)->lastHtml())->toContain('নতুন পোস্ট');
    Storage::disk('local')->assertExists($report->path);

    Notification::assertSentTo($this->owner, ReportReadyNotification::class, function (ReportReadyNotification $n) use ($report) {
        return $n->reportId === $report->id
            && str_starts_with($n->url(), '/reports/'.$report->id.'/download?')
            && str_contains($n->url(), 'signature=');
    });
});

it('marks the report failed when rendering fails', function () {
    app()->instance(PdfRenderer::class, new class implements PdfRenderer
    {
        public function render(string $html): string
        {
            throw new PdfRenderException('boom');
        }
    });

    try {
        $this->actingAs($this->owner)->post(route('reports.store'), ['range' => 7]);
    } catch (Throwable) {
        // Sync queue rethrows.
    }

    $report = Report::acrossWorkspaces()->sole();
    (new GenerateReportPdf($report->id))->failed(new RuntimeException('boom'));

    expect($report->fresh()->status)->toBe(ReportStatus::Failed)
        ->and($report->fresh()->error)->toBe('boom');
});

it('downloads with a valid signed link for any member, client included', function () {
    $report = generateReport($this->owner);
    $client = memberOf($this->workspace, WorkspaceRole::Client);

    foreach ([$this->owner, $client] as $user) {
        $response = $this->actingAs($user)->get($report->downloadUrl());
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($response->streamedContent())->toStartWith('%PDF')
            ->and($response->headers->get('Content-Disposition'))->toContain('.pdf');
    }
});

it('refuses an expired link (after 7 days)', function () {
    $report = generateReport($this->owner);
    $url = $report->downloadUrl();

    $this->travel(6)->days();
    $this->actingAs($this->owner)->get($url)->assertOk();

    $this->travel(2)->days();
    $this->actingAs($this->owner)->get($url)->assertForbidden();
});

it('refuses a tampered or unsigned link', function () {
    $report = generateReport($this->owner);
    $other = generateReport($this->owner);
    $url = $report->downloadUrl();

    $this->actingAs($this->owner)->get(route('reports.download', $report->id, absolute: false))->assertForbidden();
    $this->actingAs($this->owner)->get(str_replace("/reports/{$report->id}/", "/reports/{$other->id}/", $url))->assertForbidden();
});

it('gives a member of another workspace a 403, even with a valid link', function () {
    $report = generateReport($this->owner);

    $this->actingAs($this->stranger)->get($report->downloadUrl())->assertForbidden();
});

it('gives a removed member a 403', function () {
    $editor = memberOf($this->workspace, WorkspaceRole::Editor);
    $report = generateReport($editor);
    $url = $report->downloadUrl();

    $this->actingAs($editor)->get($url)->assertOk();

    app(WorkspaceMembers::class)->remove($this->workspace, $editor);

    $this->actingAs($editor->fresh())->get($url)->assertForbidden();
});

it('works whatever workspace is current for a member of several', function () {
    $report = generateReport($this->owner);
    $second = Workspace::createFor($this->owner, 'Second');
    expect($this->owner->fresh()->current_workspace_id)->toBe($second->id);

    $this->actingAs($this->owner->fresh())->get($report->downloadUrl())->assertOk();
});

it('lists recent reports on the dashboard with their links', function () {
    $report = generateReport($this->owner);

    $props = null;
    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(function ($page) use (&$props) {
            $props = $page->toArray()['props'];
        });

    expect($props['reports'])->toHaveCount(1)
        ->and($props['reports'][0])->toMatchArray(['id' => $report->id, 'status' => 'ready', 'kind' => 'manual'])
        ->and($props['reports'][0]['download_url'])->toContain('signature=');
});

it('prunes old report files', function () {
    $report = generateReport($this->owner);

    $this->travel(9)->days();
    $this->artisan('reports:prune')->assertSuccessful();

    Storage::disk('local')->assertMissing($report->path);
    expect(Report::acrossWorkspaces()->find($report->id))->toBeNull();
});
