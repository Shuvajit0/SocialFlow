<?php

use App\Http\Controllers\Agent\AgentController;
use App\Http\Controllers\Agent\AgentSettingsController;
use App\Http\Controllers\Agent\BrandExampleController;
use App\Http\Controllers\AiComposeController;
use App\Http\Controllers\Billing\BillingController;
use App\Http\Controllers\Billing\StripeWebhookController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ChannelAvatarController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\ChannelSettingsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailUnsubscribeController;
use App\Http\Controllers\Marketing\HomeController;
use App\Http\Controllers\Marketing\LegalPageController;
use App\Http\Controllers\Marketing\PricingController;
use App\Http\Controllers\Marketing\RobotsController;
use App\Http\Controllers\Marketing\SitemapController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PostApprovalController;
use App\Http\Controllers\PostCommentController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PostMediaController;
use App\Http\Controllers\Privacy\MetaDataDeletionController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Reports\ReportExportController;
use App\Http\Controllers\Reports\ReportUnsubscribeController;
use App\Http\Controllers\Team\CurrentWorkspaceController;
use App\Http\Controllers\Team\InvitationAcceptController;
use App\Http\Controllers\Team\InvitationController;
use App\Http\Controllers\Team\MemberController;
use App\Http\Controllers\Team\OwnershipTransferController;
use App\Http\Controllers\Team\WorkspaceController;
use App\Http\Controllers\WorkspaceSettingsController;
use Illuminate\Support\Facades\Route;

// Public pages: landing, pricing and their search / social meta (App\Support\Seo).
Route::get('/', HomeController::class)->name('home');
Route::get('pricing', PricingController::class)->name('pricing');
Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('robots.txt', RobotsController::class)->name('robots');

// Legal pages (public; templates to be reviewed by a lawyer before launch).
foreach (array_keys(LegalPageController::PAGES) as $legalPage) {
    Route::get($legalPage, LegalPageController::class)->defaults('page', $legalPage)->name('legal.'.$legalPage);
}

// "Stop these emails" links in optional emails (tips): signed, no login.
Route::get('email/unsubscribe/{user}/{type}', [EmailUnsubscribeController::class, 'show'])
    ->middleware('signed')
    ->whereNumber('user')
    ->name('email.unsubscribe');
Route::post('email/unsubscribe/{user}/{type}', [EmailUnsubscribeController::class, 'destroy'])
    ->middleware(['signed', 'throttle:20,1'])
    ->whereNumber('user')
    ->name('email.unsubscribe.confirm');

// Meta's data deletion callback (signed_request, no session) and the public
// status page its response links to.
Route::post('meta/data-deletion', [MetaDataDeletionController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('meta.data-deletion');
Route::get('data-deletion/status/{code}', [MetaDataDeletionController::class, 'show'])
    ->where('code', '[A-Za-z0-9]{1,32}')
    ->middleware('throttle:30,1')
    ->name('data-deletion.status');

// Invitation links from the email: open to guests (signed + token checked).
Route::get('invitations/{invitation}/accept', [InvitationAcceptController::class, 'show'])
    ->middleware('signed')
    ->whereNumber('invitation')
    ->name('invitations.show');
Route::post('invitations/{invitation}/accept', [InvitationAcceptController::class, 'accept'])
    ->middleware('auth')
    ->whereNumber('invitation')
    ->name('invitations.accept');

// "Stop receiving this report" from the scheduled report email: signed, no login.
Route::get('reports/unsubscribe/{workspace}/{user}', [ReportUnsubscribeController::class, 'show'])
    ->middleware('signed')
    ->whereNumber(['workspace', 'user'])
    ->name('reports.unsubscribe');
Route::post('reports/unsubscribe/{workspace}/{user}', [ReportUnsubscribeController::class, 'destroy'])
    ->middleware(['signed', 'throttle:20,1'])
    ->whereNumber(['workspace', 'user'])
    ->name('reports.unsubscribe.confirm');

// Stripe webhooks: no session, signature checked (400 when it fails).
Route::post('stripe/webhook', [StripeWebhookController::class, 'handleWebhook'])
    ->middleware('stripe.signature')
    ->name('stripe.webhook');

Route::middleware(['auth', 'verified'])->group(function () {
    // Users without any workspace land here (no `workspace` middleware, so it
    // cannot redirect to itself).
    Route::get('workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::put('current-workspace', [CurrentWorkspaceController::class, 'update'])->name('current-workspace.update');

    // Notifications span every workspace of the user: no `workspace` middleware
    // for the JSON endpoints and the opener (it switches workspace itself).
    Route::get('notifications/summary', [NotificationController::class, 'summary'])->name('notifications.summary');
    Route::get('notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');

    // Report downloads: signed (relative, so the bell can link to them) and
    // checked against the report's own workspace, not the current one.
    Route::get('reports/{report}/download', [ReportController::class, 'download'])
        ->middleware('signed:relative')
        ->whereNumber('report')
        ->name('reports.download');

    // Everything that needs a tenant goes inside the `workspace` group.
    Route::middleware('workspace')->group(function () {
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // The dashboard's onboarding checklist (owners and admins).
        Route::put('onboarding/workspace', [OnboardingController::class, 'workspace'])->name('onboarding.workspace');
        Route::post('onboarding/steps/{step}/skip', [OnboardingController::class, 'skip'])->whereAlpha('step')->name('onboarding.skip');
        Route::post('onboarding/dismiss', [OnboardingController::class, 'dismiss'])->name('onboarding.dismiss');
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('reports/export.csv', [ReportExportController::class, 'csv'])->name('reports.export.csv');
        Route::post('reports', [ReportController::class, 'store'])->middleware('throttle:10,1')->name('reports.store');

        // Channels, media and team: not for clients.
        Route::middleware('workspace.tools')->group(function () {
            Route::get('channels', [ChannelController::class, 'index'])->name('channels.index');
            Route::post('channels/connect/{provider}', [ChannelController::class, 'connect'])->name('channels.connect');
            Route::get('channels/callback/{provider}', [ChannelController::class, 'callback'])->name('channels.callback');
            Route::get('channels/{channel}/settings', [ChannelSettingsController::class, 'show'])->name('channels.settings');
            Route::post('channels/{channel}/time-slots', [ChannelSettingsController::class, 'storeSlot'])->name('channels.time-slots.store');
            Route::post('channels/{channel}/time-slots/suggested', [ChannelSettingsController::class, 'storeSuggestedSlots'])->name('channels.time-slots.suggested');
            Route::delete('channels/{channel}/time-slots/{timeSlot}', [ChannelSettingsController::class, 'destroySlot'])
                ->scopeBindings()
                ->name('channels.time-slots.destroy');

            Route::get('media', [MediaController::class, 'index'])->name('media.index');
            Route::post('media', [MediaController::class, 'store'])->name('media.store');
            Route::delete('media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');

            Route::get('members', [MemberController::class, 'index'])->name('members.index');
            Route::patch('members/{member}', [MemberController::class, 'update'])->name('members.update');
            Route::delete('members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
            Route::post('invitations', [InvitationController::class, 'store'])->name('invitations.store');
            Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');

            Route::post('posts/{post}/media', [PostMediaController::class, 'store'])->name('posts.media.store');
            Route::delete('posts/{post}/media/{media}', [PostMediaController::class, 'destroy'])->name('posts.media.destroy');

            Route::get('workspace/settings', [WorkspaceSettingsController::class, 'edit'])->name('workspace-settings.edit');
            Route::put('workspace/settings', [WorkspaceSettingsController::class, 'update'])->name('workspace-settings.update');
            // Danger zone: the billing owner only (WorkspacePolicy::deleteWorkspace).
            Route::post('workspace/transfer', [OwnershipTransferController::class, 'store'])->middleware('throttle:6,1')->name('workspace.transfer');
            Route::delete('workspace', [WorkspaceController::class, 'destroy'])->middleware('throttle:6,1')->name('workspace.destroy');
            Route::put('workspace/settings/brand', [WorkspaceSettingsController::class, 'updateBrand'])->name('workspace-settings.brand.update');
            Route::put('workspace/settings/ai', [WorkspaceSettingsController::class, 'updateAi'])->name('workspace-settings.ai.update');
            Route::put('workspace/settings/agent', [AgentSettingsController::class, 'update'])->name('workspace-settings.agent.update');
            Route::post('workspace/settings/brand-examples', [BrandExampleController::class, 'store'])->name('brand-examples.store');
            Route::post('workspace/settings/brand-examples/refresh', [BrandExampleController::class, 'refresh'])->middleware('throttle:10,1')->name('brand-examples.refresh');
            Route::patch('workspace/settings/brand-examples/{example}', [BrandExampleController::class, 'update'])->whereNumber('example')->name('brand-examples.update');
            Route::put('workspace/settings/reports', [WorkspaceSettingsController::class, 'updateReports'])->name('workspace-settings.reports.update');
            Route::post('workspace/settings/logo', [WorkspaceSettingsController::class, 'storeLogo'])->name('workspace-settings.logo.store');
            Route::delete('workspace/settings/logo', [WorkspaceSettingsController::class, 'destroyLogo'])->name('workspace-settings.logo.destroy');
        });

        // Our stored copy of a channel avatar (members, clients included).
        Route::get('channels/{channel}/avatar', ChannelAvatarController::class)->whereNumber('channel')->name('channels.avatar');

        Route::get('calendar', [CalendarController::class, 'index'])->name('calendar');

        Route::get('posts', [PostController::class, 'index'])->name('posts.index');
        Route::get('posts/create', [PostController::class, 'create'])->name('posts.create');
        Route::post('posts', [PostController::class, 'store'])->name('posts.store');
        Route::get('posts/{post}', [PostController::class, 'show'])->whereNumber('post')->name('posts.show');
        Route::get('posts/{post}/edit', [PostController::class, 'edit'])->name('posts.edit');
        Route::put('posts/{post}', [PostController::class, 'update'])->name('posts.update');
        Route::patch('posts/{post}/schedule', [PostController::class, 'reschedule'])->name('posts.reschedule');
        Route::post('posts/{post}/comments', [PostCommentController::class, 'store'])->name('posts.comments.store');

        // Composer AI helper: suggestions only (JSON), rate limited per user.
        Route::post('ai/compose', [AiComposeController::class, 'store'])->middleware('throttle:ai')->name('ai.compose');

        // Agent mode (Assistant): runs are queued; the page polls their status.
        Route::get('agent', [AgentController::class, 'index'])->name('agent.index');
        Route::post('agent/runs', [AgentController::class, 'store'])->middleware('throttle:agent')->name('agent.runs.store');
        Route::get('agent/runs/{run}', [AgentController::class, 'show'])->whereNumber('run')->name('agent.runs.show');
        Route::get('agent/runs/{run}/status', [AgentController::class, 'status'])->whereNumber('run')->name('agent.runs.status');

        // Billing: the billing owner only (WorkspacePolicy::manageBilling).
        Route::get('billing', [BillingController::class, 'show'])->name('billing.show');
        Route::post('billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:10,1')->name('billing.checkout');
        Route::put('billing/channels', [BillingController::class, 'keepChannels'])->name('billing.channels');
        Route::post('billing/portal', [BillingController::class, 'portal'])->middleware('throttle:10,1')->name('billing.portal');

        Route::get('approvals', [PostApprovalController::class, 'index'])->name('approvals.index');
        Route::post('posts/{post}/approve', [PostApprovalController::class, 'approve'])->name('posts.approve');
        Route::post('posts/{post}/reject', [PostApprovalController::class, 'reject'])->name('posts.reject');
    });
});

require __DIR__.'/settings.php';
