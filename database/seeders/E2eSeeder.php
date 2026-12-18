<?php

namespace Database\Seeders;

use App\Enums\PostStatus;
use App\Enums\PostTargetStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\BrandProfile;
use App\Models\Channel;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\TimeSlot;
use App\Models\User;
use App\Models\Workspace;
use App\Support\E2eGuard;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Data for the Playwright suite (tests/e2e). Only ever runs through
 * `php artisan e2e:prepare --env=e2e`; E2eGuard stops it anywhere else.
 */
class E2eSeeder extends Seeder
{
    public const EMAIL = 'e2e@example.com';

    public const PASSWORD = 'password';

    public const TIMEZONE = 'Asia/Dhaka';

    /** A second user with their own workspace, invited by the owner in team.spec.ts. */
    public const TEAMMATE_EMAIL = 'teammate@example.com';

    /** Members of the owner's workspace, for approval.spec.ts. */
    public const EDITOR_EMAIL = 'editor@example.com';

    public const APPROVER_EMAIL = 'approver@example.com';

    /**
     * analytics.spec.ts: a separate workspace with 180 days of fake metrics
     * history (metrics:backfill-fake), so the other specs' calendar and post
     * lists aren't flooded with published posts. Plus a client of it.
     */
    public const ANALYTICS_EMAIL = 'analytics@example.com';

    public const ANALYTICS_CLIENT_EMAIL = 'analytics-client@example.com';

    public const ANALYTICS_WORKSPACE = 'Dhaka Bakes Analytics';

    /** account.spec.ts: owns LEAVER_WORKSPACE (HEIR is its admin), hands it over, then deletes their account. */
    public const LEAVER_EMAIL = 'leaver@example.com';

    public const HEIR_EMAIL = 'heir@example.com';

    public const LEAVER_WORKSPACE = 'Leaver Studio';

    /** account.spec.ts: deletes SCRAP_WORKSPACE by typing its name. */
    public const SCRAPPER_EMAIL = 'scrapper@example.com';

    public const SCRAP_WORKSPACE = 'Scrap Workspace';

    /** admin.spec.ts: a super admin (SUPER_ADMIN_EMAILS in .env.e2e) with 2FA. */
    public const ADMIN_EMAIL = 'admin@example.com';

    /** The admin's TOTP secret (base32), so the spec can compute codes. */
    public const ADMIN_TOTP_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    /** admin.spec.ts: the workspace it finds and gives a plan override. */
    public const PARTNER_WORKSPACE = 'Comp Partner Studio';

    public function run(): void
    {
        E2eGuard::assertSafe();

        $user = User::factory()->withWorkspace()->create([
            'name' => 'E2E Owner',
            'email' => self::EMAIL,
            'password' => Hash::make(self::PASSWORD),
            'timezone' => self::TIMEZONE,
        ]);
        $workspace = $user->refresh()->currentWorkspace;
        $workspace->update(['name' => 'Dhaka Bakes HQ', 'plan' => 'pro']);

        $teammate = User::factory()->create([
            'name' => 'E2E Teammate',
            'email' => self::TEAMMATE_EMAIL,
            'password' => Hash::make(self::PASSWORD),
            'timezone' => self::TIMEZONE,
        ]);
        // Free plan, no trial (billing.spec.ts upgrades it through the fake Checkout).
        Workspace::createFor($teammate, "Teammate's Workspace", trial: false);

        // Approval is off by default; approval.spec.ts turns it on and off again.
        foreach ([[self::EDITOR_EMAIL, 'E2E Editor', WorkspaceRole::Editor], [self::APPROVER_EMAIL, 'E2E Approver', WorkspaceRole::Approver]] as [$email, $name, $role]) {
            $member = User::factory()->create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make(self::PASSWORD),
                'timezone' => self::TIMEZONE,
            ]);
            $workspace->addMember($member, $role);
            $member->switchWorkspace($workspace);
        }

        $channel = fn (SocialProvider $provider, string $name) => Channel::factory()->provider($provider)->create([
            'workspace_id' => $workspace->id,
            'name' => $name,
            'avatar_source_url' => null,
        ]);

        $facebook = $channel(SocialProvider::Facebook, 'Dhaka Bakes');
        $x = $channel(SocialProvider::X, 'Dhaka Bakes (X)');
        $linkedin = $channel(SocialProvider::LinkedIn, 'Dhaka Bakes Ltd');

        foreach ([$facebook, $x, $linkedin] as $c) {
            foreach ([1, 2, 3, 4, 5] as $day) {
                foreach (['10:00', '18:00'] as $time) {
                    TimeSlot::factory()->create([
                        'workspace_id' => $workspace->id,
                        'channel_id' => $c->id,
                        'day_of_week' => $day,
                        'time' => $time,
                        'timezone' => self::TIMEZONE,
                    ]);
                }
            }
        }

        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();

        $post = function (string $content, PostStatus $status, CarbonImmutable $at, array $channels, PostTargetStatus $target = PostTargetStatus::Pending) use ($workspace, $user): Post {
            $post = Post::factory()->create([
                'workspace_id' => $workspace->id,
                'author_id' => $user->id,
                'content' => $content,
                'status' => $status,
                'scheduled_at' => $at,
                'timezone' => self::TIMEZONE,
            ]);

            foreach ($channels as $channel) {
                PostTarget::factory()->for($post)->for($channel)->create(['status' => $target]);
            }

            return $post;
        };

        $post('E2E drag me: weekend menu is live! https://www.example.com/menu/weekend-special-offers-2026',
            PostStatus::Scheduled, $today->addDay()->setTime(10, 0), [$facebook, $x]);

        $post('আজকের অফার: সব পণ্যে ২০% ছাড়! ঢাকার সেরা মিষ্টি এখন আপনার দোরগোড়ায়।',
            PostStatus::Scheduled, $today->addDays(2)->setTime(18, 0), [$facebook, $linkedin]);

        $post('E2E draft idea: behind the scenes at the bakery',
            PostStatus::Draft, $today->addDays(3)->setTime(12, 30), [$linkedin]);

        $post('E2E publishing now: fresh bread is out',
            PostStatus::Publishing, CarbonImmutable::now()->subMinutes(2), [$facebook], PostTargetStatus::Queued);

        $post('E2E published: thank you for 1,000 followers',
            PostStatus::Published, $today->setTime(8, 0), [$x], PostTargetStatus::Published);

        // Brand context for the AI helper (ai.spec.ts; AI_DRIVER=fake).
        BrandProfile::forceCreate([
            'workspace_id' => $workspace->id,
            'voice' => 'Warm, friendly, a little playful',
            'audience' => 'Families and sweet lovers in Dhaka',
            'do_dont' => 'Always mention home delivery. Never use slang.',
        ]);

        $this->seedAnalytics();
        $this->seedPrivacy();
        $this->seedAdmin();

        // Seeded accounts are "existing customers": no checklist and no
        // onboarding emails (onboarding.spec.ts registers a fresh user).
        DB::table('workspaces')->update(['onboarding' => json_encode(['dismissed_at' => now()->toIso8601String()])]);
        DB::table('users')->update(['welcome_sent_at' => now(), 'tips_sent_at' => now()]);
    }

    protected function seedAdmin(): void
    {
        User::factory()->create([
            'name' => 'E2E Super Admin',
            'email' => self::ADMIN_EMAIL,
            'password' => Hash::make(self::PASSWORD),
            'timezone' => self::TIMEZONE,
            'two_factor_secret' => encrypt(self::ADMIN_TOTP_SECRET),
            'two_factor_recovery_codes' => encrypt(json_encode(['e2e-recovery-code'])),
            'two_factor_confirmed_at' => now(),
        ]);

        $partner = User::factory()->create([
            'name' => 'E2E Partner',
            'email' => 'partner@example.com',
            'password' => Hash::make(self::PASSWORD),
            'timezone' => self::TIMEZONE,
        ]);
        Workspace::createFor($partner, self::PARTNER_WORKSPACE, trial: false);
    }

    protected function seedPrivacy(): void
    {
        $make = fn (string $name, string $email) => User::factory()->withWorkspace()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make(self::PASSWORD),
            'timezone' => self::TIMEZONE,
        ])->refresh();

        $leaver = $make('E2E Leaver', self::LEAVER_EMAIL);
        $leaver->currentWorkspace->update(['name' => self::LEAVER_WORKSPACE]);
        $heir = $make('E2E Heir', self::HEIR_EMAIL);
        $leaver->currentWorkspace->addMember($heir, WorkspaceRole::Admin);

        $scrapper = $make('E2E Scrapper', self::SCRAPPER_EMAIL);
        $scrapper->currentWorkspace->update(['name' => self::SCRAP_WORKSPACE]);
    }

    protected function seedAnalytics(): void
    {
        $analyst = User::factory()->withWorkspace()->create([
            'name' => 'E2E Analyst',
            'email' => self::ANALYTICS_EMAIL,
            'password' => Hash::make(self::PASSWORD),
            'timezone' => self::TIMEZONE,
        ]);
        $workspace = $analyst->refresh()->currentWorkspace;
        $workspace->update(['name' => self::ANALYTICS_WORKSPACE, 'plan' => 'agency']);

        foreach ([[SocialProvider::Facebook, 'Dhaka Analytics'], [SocialProvider::X, 'Dhaka Analytics (X)'], [SocialProvider::LinkedIn, 'Dhaka Analytics Ltd']] as [$provider, $name]) {
            Channel::factory()->provider($provider)->create([
                'workspace_id' => $workspace->id,
                'name' => $name,
                'avatar_source_url' => null,
            ]);
        }

        $client = User::factory()->create([
            'name' => 'E2E Analytics Client',
            'email' => self::ANALYTICS_CLIENT_EMAIL,
            'password' => Hash::make(self::PASSWORD),
            'timezone' => self::TIMEZONE,
        ]);
        $workspace->addMember($client, WorkspaceRole::Client);
        $client->switchWorkspace($workspace);

        $exit = Artisan::call('metrics:backfill-fake', ['--days' => 180, '--workspace' => $workspace->id]);

        if ($exit !== 0) {
            throw new RuntimeException('metrics:backfill-fake failed: '.Artisan::output());
        }

        // Brand examples from the backfilled engagement, for agent.spec.ts.
        Artisan::call('brand-examples:refresh');
    }
}
