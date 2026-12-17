<?php

use App\Enums\AgentRunStatus;
use App\Enums\ApprovalAction;
use App\Enums\MetricCheckpoint;
use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Jobs\ProcessMedia;
use App\Jobs\PublishToChannel;
use App\Models\AdminAuditLog;
use App\Models\AgentRun;
use App\Models\AiCreditBalance;
use App\Models\Approval;
use App\Models\Channel;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostMetric;
use App\Models\PostTarget;
use App\Models\TimeSlot;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\Agent\AgentPostCreator;
use App\Services\Agent\Drivers\AgentDriver;
use App\Services\Agent\Drivers\AgentDriverManager;
use App\Services\Agent\Exceptions\ToolRefused;
use App\Services\Ai\AiCredits;
use App\Services\Ai\AiWriter;
use App\Services\Ai\AiWriterManager;
use App\Services\Reports\Pdf\ChromePdfRenderer;
use App\Services\Reports\Pdf\PdfRenderer;
use App\Services\Social\FakeProvider;
use App\Services\Social\FakeProviderState;
use App\Services\Social\SocialProviderManager;
use App\Support\ApprovalSettings;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Support\ScriptedAgentDriver;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run against an in-memory SQLite database (see phpunit.xml)
| and are refreshed between tests.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Publishing helpers
|--------------------------------------------------------------------------
*/

/**
 * A post in the `publishing` state with one queued target per channel, as
 * DispatchDuePosts leaves it.
 *
 * @param  array<int, Channel>  $channels
 */
function publishingPost(array $channels, array $postAttributes = []): Post
{
    $post = Post::factory()->create([
        'workspace_id' => $channels[0]->workspace_id,
        'status' => PostStatus::Publishing,
        'scheduled_at' => now()->subMinute(),
        ...$postAttributes,
    ]);

    foreach ($channels as $channel) {
        PostTarget::factory()->for($post)->for($channel)->queued()->create();
    }

    return $post;
}

/**
 * A queued target on a fresh Facebook channel (or the given channel).
 */
function queuedTarget(?Channel $channel = null): PostTarget
{
    $channel ??= Channel::factory()->provider(SocialProvider::Facebook)->create();

    return publishingPost([$channel])->targets()->acrossWorkspaces()->firstOrFail();
}

/**
 * Run a PublishToChannel job in-process with fake queue interactions
 * (so release() can be asserted). Pass the same job again to simulate a retry.
 */
function runPublishJob(PostTarget|PublishToChannel $targetOrJob): PublishToChannel
{
    $job = $targetOrJob instanceof PublishToChannel
        ? $targetOrJob
        : new PublishToChannel($targetOrJob->id);

    $job->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

function fakeState(): FakeProviderState
{
    return app(FakeProviderState::class);
}

/**
 * Raw (unscoped, unhydrated-by-scope) fresh copy of a target.
 */
function freshTarget(PostTarget $target): PostTarget
{
    return PostTarget::acrossWorkspaces()->findOrFail($target->id);
}

function freshPost(Post $post): Post
{
    return Post::acrossWorkspaces()->findOrFail($post->id);
}

/*
|--------------------------------------------------------------------------
| Media helpers
|--------------------------------------------------------------------------
*/

/**
 * A media row (default: ready image) with its original stored on the fake disk.
 */
function storedMedia(Workspace $workspace, array $attributes = [], ?UploadedFile $file = null): Media
{
    $file ??= UploadedFile::fake()->image('photo.jpg', 1200, 800);
    $path = $file->storeAs("workspaces/{$workspace->id}/media", Str::uuid().'.'.$file->extension(), config('media.disk'));

    return Media::factory()->create([
        'workspace_id' => $workspace->id,
        'path' => $path,
        'size' => $file->getSize(),
        ...$attributes,
    ]);
}

function freshMedia(Media $media): Media
{
    return Media::acrossWorkspaces()->withTrashed()->findOrFail($media->id);
}

function runProcessMedia(Media $media): void
{
    app()->call([new ProcessMedia($media->id), 'handle']);
}

/*
|--------------------------------------------------------------------------
| Composer helpers
|--------------------------------------------------------------------------
*/

/**
 * A composer form payload (defaults: schedule tomorrow 10:00 UTC).
 *
 * @param  array<int, Channel>  $channels
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function postPayload(array $channels, array $overrides = []): array
{
    return [
        'action' => 'schedule',
        'content' => 'Hello from SocialFlow!',
        'channel_ids' => array_map(fn (Channel $c) => $c->id, $channels),
        'overrides' => [],
        'media_ids' => [],
        'scheduled_at' => now()->addDay()->format('Y-m-d').'T10:00',
        'timezone' => 'UTC',
        ...$overrides,
    ];
}

/**
 * A channel in the given workspace.
 */
function channelIn(Workspace $workspace, SocialProvider $provider = SocialProvider::Facebook, array $attributes = []): Channel
{
    return Channel::factory()->provider($provider)->create(['workspace_id' => $workspace->id, ...$attributes]);
}

/*
|--------------------------------------------------------------------------
| Calendar / queue helpers
|--------------------------------------------------------------------------
*/

/**
 * A user with the given role in the workspace, switched to it.
 */
function memberOf(Workspace $workspace, WorkspaceRole $role): User
{
    $user = User::factory()->create();
    $workspace->addMember($user, $role);
    $user->switchWorkspace($workspace);

    return $user;
}

/**
 * A weekly queue slot (day 0 = Sunday) on the channel.
 */
function slotFor(Channel $channel, int $dayOfWeek, string $time, string $timezone = 'UTC'): TimeSlot
{
    return TimeSlot::factory()->create([
        'workspace_id' => $channel->workspace_id,
        'channel_id' => $channel->id,
        'day_of_week' => $dayOfWeek,
        'time' => $time,
        'timezone' => $timezone,
    ]);
}

/**
 * A post on the given channels with the given status and UTC time.
 *
 * @param  array<int, Channel>  $channels
 */
function postOn(array $channels, PostStatus $status, DateTimeInterface|string|null $at, array $attributes = []): Post
{
    $post = Post::factory()->create([
        'workspace_id' => $channels[0]->workspace_id,
        'status' => $status,
        'scheduled_at' => $at,
        ...$attributes,
    ]);

    foreach ($channels as $channel) {
        PostTarget::factory()->for($post)->for($channel)->create();
    }

    return $post;
}

/*
|--------------------------------------------------------------------------
| Team helpers
|--------------------------------------------------------------------------
*/

/**
 * A pending invitation with a known plain token.
 *
 * @return array{0: WorkspaceInvitation, 1: string}
 */
function invitationFor(Workspace $workspace, string $email, WorkspaceRole $role = WorkspaceRole::Editor, array $attributes = []): array
{
    $token = Str::random(40);
    $invitation = WorkspaceInvitation::factory()->withToken($token)->create([
        'workspace_id' => $workspace->id,
        'email' => $email,
        'role' => $role,
        ...$attributes,
    ]);

    return [$invitation, $token];
}

function acceptLink(WorkspaceInvitation $invitation, string $token): string
{
    return $invitation->acceptUrl($token);
}

/**
 * A workspace (on the given plan) and its billing owner.
 *
 * @return array{0: Workspace, 1: User}
 */
function teamWorkspace(string $plan = 'pro'): array
{
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->ownedBy($owner)->create(['plan' => $plan]);

    return [$workspace, $owner->fresh()];
}

/*
|--------------------------------------------------------------------------
| Approval helpers
|--------------------------------------------------------------------------
*/

/**
 * Store approval settings on the workspace (docs/PLAN.md approval workflow).
 *
 * @param  array<int, Channel>  $channels  only these channels need approval (empty = all)
 */
function requireApproval(Workspace $workspace, bool $adminsBypass = true, array $channels = [], bool $allowSelfApproval = false): void
{
    (new ApprovalSettings(
        required: true,
        channelIds: array_map(fn (Channel $c) => $c->id, $channels),
        adminsBypass: $adminsBypass,
        allowSelfApproval: $allowSelfApproval,
    ))->saveTo($workspace->fresh());
}

/**
 * A post waiting for approval, submitted by $submitter (history row included).
 *
 * @param  array<int, Channel>  $channels
 */
function pendingPost(array $channels, User $submitter, DateTimeInterface|string|null $at = null, array $attributes = []): Post
{
    $post = postOn($channels, PostStatus::PendingApproval, $at ?? now()->addDay(), ['author_id' => $submitter->id, ...$attributes]);

    $approval = new Approval(['post_id' => $post->id, 'user_id' => $submitter->id, 'action' => ApprovalAction::Submitted]);
    $approval->workspace_id = $post->workspace_id;
    $approval->save();

    return $post;
}

/*
|--------------------------------------------------------------------------
| Analytics helpers
|--------------------------------------------------------------------------
*/

/**
 * A target already published on the channel at $publishedAt (its post in
 * $postStatus, published unless a test needs a draft).
 */
function publishedTarget(Channel $channel, DateTimeInterface|string $publishedAt, PostStatus $postStatus = PostStatus::Published, array $postAttributes = []): PostTarget
{
    $post = Post::factory()->create([
        'workspace_id' => $channel->workspace_id,
        'status' => $postStatus,
        'scheduled_at' => $publishedAt,
        ...$postAttributes,
    ]);

    $target = PostTarget::factory()->for($post)->for($channel)->create();
    $target->forceFill([
        'status' => PostTargetStatus::Published,
        'external_post_id' => 'ext_'.$target->id,
        'url' => 'https://fake.socialflow.test/posts/ext_'.$target->id,
        'published_at' => $publishedAt,
    ])->save();

    return $target->refresh();
}

/**
 * A stored snapshot. Counters default to 0; bucket_at defaults to captured_at.
 *
 * @param  array<string, int>  $counters
 */
function snapshotOf(PostTarget $target, array $counters, DateTimeInterface|string $capturedAt, ?MetricCheckpoint $checkpoint = null): PostMetric
{
    return PostMetric::factory()->for($target, 'postTarget')->create([
        'likes' => 0, 'comments' => 0, 'shares' => 0, 'impressions' => 0, 'reach' => 0, 'clicks' => 0,
        ...$counters,
        'checkpoint' => $checkpoint,
        'captured_at' => $capturedAt,
        'bucket_at' => $checkpoint?->dueAt($target->published_at) ?? $capturedAt,
    ]);
}

/**
 * A published target with a 7d snapshot (or the given checkpoint) and the
 * given media attached to its post.
 *
 * @param  array<string, int>  $counters
 * @param  array<int, string>  $media  'image' / 'video'
 */
function insightPost(Channel $channel, string $publishedAt, array $counters, array $media = [], ?MetricCheckpoint $checkpoint = MetricCheckpoint::OneWeek, PostStatus $status = PostStatus::Published): PostTarget
{
    $target = publishedTarget($channel, $publishedAt, $status);

    if ($checkpoint !== null) {
        snapshotOf($target, $counters, $checkpoint->dueAt($target->published_at), $checkpoint);
    }

    foreach ($media as $i => $type) {
        $item = $type === 'video'
            ? Media::factory()->video()->create(['workspace_id' => $channel->workspace_id])
            : Media::factory()->create(['workspace_id' => $channel->workspace_id]);
        Post::acrossWorkspaces()->findOrFail($target->post_id)->media()->attach($item->id, ['order' => $i]);
    }

    return $target;
}

/**
 * Serve every platform with the given provider (null = back to config).
 *
 * @param  (Closure(SocialProvider): App\Services\Social\SocialProvider)|null  $factory
 */
function useProviders(?Closure $factory): void
{
    app(SocialProviderManager::class)->resolveUsing($factory);
}

/**
 * The FakeProvider with the given failure rates (0..1).
 *
 * @param  array<string, float>  $rates
 */
function fakeProviderFor(SocialProvider $platform, array $rates = []): FakeProvider
{
    $config = config('social.fake');
    $config['failure_rates'] = [...$config['failure_rates'], ...$rates];

    return new FakeProvider($platform, $config, app(FakeProviderState::class));
}

/*
|--------------------------------------------------------------------------
| Report helpers
|--------------------------------------------------------------------------
*/

/**
 * The real Chrome renderer, or skip when no Chrome binary is installed
 * (never skipped on CI: there it fails instead).
 */
function realChromeRenderer(): ChromePdfRenderer
{
    $binary = ChromePdfRenderer::findBinary(env('REPORTS_CHROME_PATH') ?: null);

    if ($binary === null) {
        if (env('CI')) {
            test()->fail('No Chrome binary on CI: set REPORTS_CHROME_PATH.');
        }

        test()->markTestSkipped('No Chrome / Chromium binary installed.');
    }

    $renderer = new ChromePdfRenderer($binary, 60);
    app()->instance(PdfRenderer::class, $renderer);

    return $renderer;
}

/**
 * Run a poppler tool (pdftotext / pdffonts) on PDF bytes.
 */
function popplerOn(string $tool, string $pdf, array $args = []): string
{
    if ((new ExecutableFinder)->find($tool) === null) {
        if (env('CI')) {
            test()->fail("{$tool} is missing on CI (install poppler-utils).");
        }

        test()->markTestSkipped("{$tool} (poppler-utils) is not installed.");
    }

    $file = tempnam(sys_get_temp_dir(), 'pdf');
    file_put_contents($file, $pdf);

    try {
        $process = new Process([$tool, ...$args, $file, ...($tool === 'pdftotext' ? ['-'] : [])]);
        $process->mustRun();

        return $process->getOutput();
    } finally {
        @unlink($file);
    }
}

/**
 * NFC, no whitespace: pdftotext may split or reorder spaces (RTL, conjuncts).
 */
function squashText(string $text): string
{
    return (string) preg_replace('/\s+/u', '', Normalizer::normalize($text, Normalizer::FORM_C) ?: $text);
}

/*
|--------------------------------------------------------------------------
| AI helpers
|--------------------------------------------------------------------------
*/

/**
 * Serve AI calls with the given writer (null = back to config('assistant.driver')).
 */
function useAiWriter(?AiWriter $writer): void
{
    app(AiWriterManager::class)->resolveUsing($writer === null ? null : fn () => $writer);
}

/**
 * Set this month's text credits used so exactly $remaining are left.
 */
function leaveAiCredits(Workspace $workspace, int $remaining): AiCreditBalance
{
    $balance = app(AiCredits::class)->balanceFor($workspace);
    DB::table('ai_credit_balances')->where('id', $balance->id)->update([
        'text_credits_used' => max(0, $balance->text_credits_limit - $remaining),
        'text_credits_reserved' => 0,
    ]);

    return $balance->refresh();
}

function aiBalance(Workspace $workspace): AiCreditBalance
{
    return app(AiCredits::class)->balanceFor($workspace);
}

/*
|--------------------------------------------------------------------------
| Agent mode helpers
|--------------------------------------------------------------------------
*/

/**
 * Serve agent runs with the given driver (null = back to config).
 */
function useAgentDriver(?AgentDriver $driver): void
{
    app(AgentDriverManager::class)->resolveUsing($driver === null ? null : fn () => $driver);
}

/**
 * Start a run as $user through the HTTP endpoint (the sync test queue runs
 * it at once) and return it, fresh.
 */
function startAgentRun(User $user, int $posts = 3, string $goal = 'Next week posts about the winter menu'): AgentRun
{
    test()->actingAs($user)->post('/agent/runs', ['goal' => $goal, 'requested_posts' => $posts])->assertRedirect();

    return AgentRun::acrossWorkspaces()->latest('id')->firstOrFail();
}

function agentPosts(Workspace $workspace): Collection
{
    return Post::acrossWorkspaces()->where('workspace_id', $workspace->id)->where('source', 'agent')->orderBy('id')->get();
}

/**
 * Real concurrency for the daily cap: a file SQLite database shared by
 * forked worker processes, each with its own connection, all creating agent
 * drafts for one workspace at once.
 *
 * @return array{created: int, refused: int, errors: int}
 */
function agentRaceInSeparateProcesses(int $workers, int $attemptsEach): array
{
    $path = sys_get_temp_dir().'/socialflow-agent-race-'.Str::random(8).'.sqlite';
    touch($path);

    config(['database.connections.race' => [
        'driver' => 'sqlite', 'database' => $path, 'prefix' => '', 'foreign_key_constraints' => true, 'busy_timeout' => 10000,
    ]]);

    try {
        Artisan::call('migrate', ['--database' => 'race', '--force' => true]);
        $default = config('database.default');
        config(['database.default' => 'race']);
        DB::purge('race');

        $owner = User::factory()->create();
        $workspace = Workspace::factory()->ownedBy($owner)->create(['plan' => 'pro']);
        $channels = collect(range(1, 5))->map(fn () => channelIn($workspace, SocialProvider::Facebook));
        $runs = collect(range(1, $workers))->map(fn () => AgentRun::factory()->create([
            'workspace_id' => $workspace->id, 'user_id' => $owner->id, 'requested_posts' => 10,
            'status' => AgentRunStatus::Running, 'reserved_credits' => 100,
        ]));
        DB::disconnect('race');

        $pids = [];

        foreach ($runs as $w => $run) {
            $pid = pcntl_fork();

            if ($pid === 0) {
                // Child: own connection, then all attempts as fast as possible.
                DB::purge('race');
                $created = $refused = $errors = 0;

                app(CurrentWorkspace::class)->set($workspace->id);
                $creator = app(AgentPostCreator::class);
                $texts = ScriptedAgentDriver::distinctTexts(12);

                for ($i = 0; $i < $attemptsEach; $i++) {
                    try {
                        $creator->create($run, $texts[($w * $attemptsEach + $i) % 12]." (worker {$w}, try {$i})", [$channels[($w + $i) % 5]->id], [], null);
                        $created++;
                    } catch (ToolRefused) {
                        $refused++;
                    } catch (Throwable $e) {
                        fwrite(STDERR, $e->getMessage()."\n");
                        $errors++;
                    }
                }

                file_put_contents("{$path}.{$w}", json_encode(compact('created', 'refused', 'errors')));
                posix_kill(getmypid(), SIGKILL);
            }

            $pids[] = $pid;
        }

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $total = ['created' => 0, 'refused' => 0, 'errors' => 0];

        foreach (array_keys($pids) as $w) {
            $part = json_decode((string) @file_get_contents("{$path}.{$w}"), true) ?: ['errors' => 1];

            foreach ($total as $key => $value) {
                $total[$key] = $value + (int) ($part[$key] ?? 0);
            }

            @unlink("{$path}.{$w}");
        }

        DB::purge('race');
        $total['stored'] = DB::connection('race')->table('posts')->where('source', 'agent')->count();
        expect($total['stored'])->toBe($total['created']);

        config(['database.default' => $default]);

        return $total;
    } finally {
        DB::purge('race');
        @unlink($path);
    }
}

/*
|--------------------------------------------------------------------------
| Billing helpers (Stripe webhooks signed locally, no network)
|--------------------------------------------------------------------------
*/

/**
 * Make the workspace a Stripe customer (as Checkout would).
 */
function billingCustomer(Workspace $workspace): Workspace
{
    $workspace->forceFill(['stripe_id' => 'cus_test_'.$workspace->id])->save();

    return $workspace->fresh();
}

/**
 * A Stripe subscription object for the workspace's customer.
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function stripeSubscription(Workspace $workspace, string $price, string $status = 'active', string $id = 'sub_test_1', array $extra = []): array
{
    return array_merge([
        'id' => $id,
        'object' => 'subscription',
        'customer' => $workspace->stripe_id,
        'status' => $status,
        'metadata' => ['type' => 'default', 'workspace_id' => (string) $workspace->id],
        'cancel_at_period_end' => false,
        'cancel_at' => null,
        'canceled_at' => null,
        'trial_end' => null,
        'items' => ['object' => 'list', 'data' => [[
            'id' => 'si_'.$id,
            'object' => 'subscription_item',
            'quantity' => 1,
            'price' => ['id' => $price, 'product' => 'prod_test'],
        ]]],
    ], $extra);
}

/**
 * A Stripe invoice object for the workspace's customer.
 *
 * @return array<string, mixed>
 */
function stripeInvoice(Workspace $workspace, string $subscriptionId = 'sub_test_1'): array
{
    return [
        'id' => 'in_'.Str::random(10),
        'object' => 'invoice',
        'customer' => $workspace->stripe_id,
        'parent' => ['subscription_details' => ['subscription' => $subscriptionId, 'metadata' => []]],
        'metadata' => [],
    ];
}

/**
 * @param  array<string, mixed>  $object
 * @return array<string, mixed>
 */
function stripeEvent(string $type, array $object, ?string $id = null, ?int $created = null): array
{
    return [
        'id' => $id ?? 'evt_'.Str::random(16),
        'object' => 'event',
        'type' => $type,
        'created' => $created ?? now()->getTimestamp(),
        'data' => ['object' => $object],
    ];
}

/**
 * POST the event to the webhook with a valid Stripe-Signature header (or the
 * given header, to test a bad one).
 *
 * @param  array<string, mixed>|string  $event
 */
function postStripeEvent(array|string $event, ?string $signature = null): TestResponse
{
    $body = is_string($event) ? $event : json_encode($event, JSON_THROW_ON_ERROR);
    // Stripe's SDK checks the tolerance against the real clock, not Carbon's.
    $timestamp = time();
    $signature ??= 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, (string) config('cashier.webhook.secret'));

    return test()->call('POST', '/stripe/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => $signature,
    ], $body);
}

/**
 * Subscribe the workspace through webhook events (as Checkout completing
 * would) and return it fresh.
 */
function subscribeVia(Workspace $workspace, string $price, string $id = 'sub_test_1'): Workspace
{
    postStripeEvent(stripeEvent('customer.subscription.created', stripeSubscription($workspace, $price, id: $id)))->assertOk();

    return $workspace->fresh();
}

/*
|--------------------------------------------------------------------------
| Super-admin panel helpers
|--------------------------------------------------------------------------
*/

/**
 * A super admin: listed in SUPER_ADMIN_EMAILS, verified, 2FA confirmed.
 */
function superAdmin(array $attributes = [], bool $twoFactor = true): User
{
    $factory = User::factory();
    $user = ($twoFactor ? $factory->withTwoFactor() : $factory)->create($attributes);
    config(['admin.emails' => [...(array) config('admin.emails', []), mb_strtolower($user->email)]]);

    return $user;
}

/**
 * Start viewing as $target through the panel (as the given admin).
 */
function impersonate(User $admin, User $target, string $reason = 'Customer ticket #123'): TestResponse
{
    return test()->actingAs($admin)->post(route('admin.users.impersonate', $target), ['reason' => $reason]);
}

/**
 * @return Collection<int, AdminAuditLog>
 */
function auditRows(?string $action = null): Collection
{
    return AdminAuditLog::query()->when($action, fn ($q) => $q->where('action', $action))->orderBy('id')->get();
}
