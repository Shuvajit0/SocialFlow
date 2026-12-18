# Social media automation platform: plan and architecture

Dec 12, 2026 · @Shuvojit Roy

## Overview

Laravel diye ekta multi-tenant SaaS banabo: ek dashboard theke Facebook, Instagram, X, LinkedIn, TikTok, YouTube ar Pinterest-e post likha, schedule, approve, publish ar analytics. Buffer-er moto shohoj UX, Postiz-er moto AI + automation, ar ekta **Agent mode** jekhane AI nijei plan kore, likhe, schedule kore ar result dekhe strategy thik kore.

**Target user:** small business, agency, creator. Agency-r jonno multi-workspace + client approval shobcheye boro selling point.

**Differentiator:** Buffer/Postiz-e AI mainly caption helper. Amader Agent mode pura content calendar chalabe, kintu manush-er approval gate thakbe.

**Shobcheye boro jhuki code na, platform approval.** Prottek platform-e app review lagbe; review chara TikTok ar Pinterest post private thake. Tai development-er shathe shathe prothom mash thekei app review shuru korte hobe.

## Features

MVP-te shudhu scheduling, 3 ta platform ar basic AI; baki gulo dhape dhape ashbe.

| Feature | MVP | Phase 2 | Phase 3 |
| --- | --- | --- | --- |
| Post composer (text, image, video, per-platform preview) | Yes |  |  |
| Calendar + queue + time slots | Yes |  |  |
| Platforms | Facebook Page, Instagram, LinkedIn | X, YouTube, Pinterest | TikTok (audit-er por) |
| Media library (S3) | Yes |  |  |
| AI caption, hashtag, rewrite, translate (Bangla/English) | Yes |  |  |
| AI image generation |  | Yes |  |
| Workspaces + team roles | Basic (owner, member) | Approval workflow, client portal |  |
| Analytics | Post-level stats | Dashboard, best time to post | AI insight report |
| RSS / auto-post, recurring post, evergreen queue |  | Yes |  |
| Agent mode |  | Assistant (suggest only) | Autopilot (approval gate shoho) |
| Public API + webhooks, MCP server |  |  | Yes |
| Billing (Stripe / SSLCommerz) | Yes |  |  |

## Platform integration

Shob platform OAuth 2.0 use kore; X chara baki shob API free, kintu prottek-er app review ache. Review-er age TikTok, Pinterest ar YouTube-er post private thake.

| Platform | API | Review / gate | Main limit | Cost |
| --- | --- | --- | --- | --- |
| Facebook Page | Graph API (`pages_manage_posts`) | Meta App Review + Business Verification | Graph API rate limit | Free |
| Instagram | Instagram Graph API (Business/Creator account) | Meta App Review | 100 API post / 24 ghonta per account; container 24 ghonta-y expire | Free |
| X (Twitter) | X API v2 | Developer account | Pay-per-use credit | $0.015 per post, link thakle $0.20 |
| LinkedIn | Community Management API | Development tier, tarpor Standard tier; registered company + verified Page lagbe | Tier onujayi | Free |
| TikTok | Content Posting API (Direct Post / Upload to inbox) | Audit-er age shob post private, 24 ghonta-y max 5 user | \~15 post/din per creator | Free |
| YouTube | Data API v3 `videos.insert` | Unverified project-er upload private; audit lagbe | Default quota: din-e \~100 upload call, baki endpoint 10,000 unit | Free |
| Pinterest | API v5 `POST /v5/pins` | Trial theke Standard (demo video) | Trial: 1,000 request/din, Pin shudhu nijer kache visible | Free |

**Design rule:** prottek platform ekta `Provider` class (Postiz-er `SocialAbstract` pattern-er moto): `authorize()`, `refreshToken()`, `publish()`, `fetchAnalytics()`, `limits()`. Notun platform jog korte shudhu ekta class.

Sources: [X pricing](https://docs.x.com/x-api/getting-started/pricing), [Instagram publishing](https://developers.facebook.com/documentation/instagram-platform/content-publishing), [TikTok guidelines](https://developers.tiktok.com/docs/en/content-sharing-guidelines), [YouTube quota](https://developers.google.com/youtube/data/determine_quota_cost), [LinkedIn app review](https://learn.microsoft.com/en-us/linkedin/marketing/community-management-app-review), [Pinterest access tiers](https://developers.pinterest.com/docs/key-concepts/access-tiers/)

## System architecture

Web app shudhu data save kore ar job queue-te dey; social platform-e asol call shob background worker kore. Tai slow API ba error-e user-er UI kokhono atke na.

*Diagram: Only background workers talk to social platforms (system architecture · Laravel monolith + queue workers)*

- **Laravel web app:** UI serve, validation, policy (ke ki korte pare), post save. Platform API sorasori call kore na.
- **Scheduler:** proti minute due post khuje Redis queue-te publish job dey.
- **Queue workers (Horizon):** publish, metrics sync, media processing, Agent run; prottek platform-er alada queue.
- **Provider classes:** prottek platform-er OAuth, publish, analytics code ek jaygay; notun platform = notun class.
- **AI agent:** brand profile ar analytics pore post draft kore DB-te rakhe; publish hoy shudhu approval-er por, normal pipeline diye.
- **Reverb:** approval request, publish result, agent progress browser-e live dekhay.

## Tech stack

Laravel 13 + Inertia + React ekta monolith hishebe shuru korbo; alada microservice MVP-te lagbe na.

| Layer | Choice | Keno |
| --- | --- | --- |
| Backend | Laravel 13, PHP 8.3+ | Apnar pochonder stack; queue, scheduler, auth sob built-in |
| Frontend | Inertia.js + React + Tailwind (Laravel React starter kit) | SPA feel, alada API lagbe na; calendar-er jonno FullCalendar |
| Database | PostgreSQL | JSONB (platform-specific settings), time-series analytics |
| Queue + cache | Redis + Laravel Horizon | Publish job, retry, monitoring dashboard |
| Scheduler | Laravel Scheduler (`schedule:run` every minute) | Due post dispatch |
| Media | S3 / Cloudflare R2 + FFmpeg (`pbmedia/laravel-ffmpeg`) | Video resize/transcode, platform-wise format |
| OAuth | Laravel Socialite + SocialiteProviders | FB, LinkedIn, TikTok, Pinterest, X driver ready |
| AI | `laravel/ai` (official Laravel AI SDK) | Agent, tools, memory, OpenAI/Anthropic/Gemini ek API-te |
| Realtime | Laravel Reverb | Approval notification, agent progress live |
| Billing | Laravel Cashier (Stripe) + SSLCommerz/bKash (BD market) | Subscription plan |
| Roles | `spatie/laravel-permission` | Workspace role |
| Multi-tenancy | Workspace-scoped (`workspace_id` column + global scope) | Shohoj; alada DB lagbe na |
| Hosting | Laravel Cloud ba Forge + VPS | Queue worker + scheduler shohoje |

Postiz scheduling-er jonno Temporal use kore; Laravel-e Horizon + DB-state + idempotent job diye shei reliability pawa jay, extra service chara.

Sources: [Laravel AI SDK](https://laravel.com/docs/ai-sdk), [Postiz architecture](https://docs.postiz.com/howitworks.md)

## Database design

Mul idea: ekta `post` (content) onek `post_targets`-e jay (prottek channel-e alada status, alada result). Ei split-tai publish, retry ar analytics shohoj kore.

| Table | Main columns | Note |
| --- | --- | --- |
| `users` | name, email, password, timezone |  |
| `workspaces` | name, owner\_id, plan, settings (jsonb), agent\_paused, agent\_daily\_cap | Tenant boundary; `agent_paused` = workspace kill switch |
| `workspace_user` | workspace\_id, user\_id, role | owner / admin / editor / approver / client |
| `channels` | workspace\_id, provider, external\_id, name, avatar, access\_token (encrypted), refresh\_token (encrypted), token\_expires\_at, status | Ekta connected account/page |
| `posts` | workspace\_id, author\_id, content, status, scheduled\_at, timezone, source (manual / agent / rss), agent\_run\_id | draft, pending\_approval, approved, scheduled, publishing, published, failed |
| `post_targets` | post\_id, channel\_id, override\_content, settings (jsonb), status, external\_post\_id, url, error, attempts, locked\_at, job\_uuid, publish\_started\_at, published\_at | Prottek platform-er result; `locked_at` + `job_uuid` crash recovery-r jonno |
| `media` | workspace\_id, path, mime, size, width, height, duration, variants (jsonb), expires\_at, last\_attached\_at | `expires_at` null = rakhbo; set thakle cleanup job delete korbe |
| `media_post` | post\_id, media\_id, order | Media kon post-e use hocche (reference) |
| `approvals` | post\_id, reviewer\_id, decision, comment | Approval history |
| `comments` | post\_id, user\_id, body | Team internal note |
| `time_slots` | channel\_id, day\_of\_week, time | Buffer-style queue |
| `post_metrics` | post\_target\_id, likes, comments, shares, impressions, reach, clicks, captured\_at | Snapshot, time-series |
| `channel_metrics` | channel\_id, followers, impressions, date | Daily |
| `agent_runs` | workspace\_id, goal, mode, status, plan (jsonb), input\_tokens, output\_tokens, credits\_used | Agent mode session |
| `agent_steps` | agent\_run\_id, tool, input (jsonb), output (jsonb), created\_at | Audit log |
| `brand_profiles` | workspace\_id, voice, audience, do\_dont | AI-r jonno brand context |
| `brand_examples` | workspace\_id, channel\_id, post\_target\_id, content\_snapshot, engagement\_rate, source (auto / pinned), excluded | Sera post-er udahoron, platform-wise |
| `ai_credit_balances` | workspace\_id, period\_start, text\_credits\_limit, text\_credits\_used, image\_credits\_limit, image\_credits\_used | Monthly, plan theke |
| `ai_credit_ledger` | workspace\_id, user\_id, agent\_run\_id, type (text / image), credits, model, tokens, status (reserved / charged / refunded), created\_at | Prottek AI call-er hishab |
| `subscriptions` | Cashier table |  |

Token shob `encrypted` cast diye rakhbo, ar `posts`/`post_targets`-e `scheduled_at` + `status` index.

## Scheduling and publishing engine

Proti minute scheduler due post khuje queue-te dey; prottek channel-er publish alada job, tai ek platform fail korle baki gulo atke na.

1. `schedule:run` proti minute `DispatchDuePosts` chalay: `status = scheduled AND scheduled_at <= now()`, `lockForUpdate()` diye row lock, status `publishing` kore.
2. Prottek `post_target`-er jonno `PublishToChannel` job, provider-wise queue-te (`publish-instagram`, `publish-x` ...), jate ek platform slow hole onno gulo na atke.
3. Job: token expire hole age refresh, media variant ready ache kina check, tarpor `Provider::publish()`.
4. Success hole `external_post_id`, `url`, `published_at` save; sob target shesh hole `post.status = published`.
5. Fail hole error type dekhe: rate limit hole `release()` delay shoho; token invalid hole channel `needs_reconnect` ar user-ke notification; baki error-e exponential backoff (1m, 5m, 30m), 3 bar por `failed`.
6. Idempotency: job shuru-r age `external_post_id` already ache kina check, jate retry-te duplicate post na hoy.

**Crash recovery (`locked_at` + `job_uuid`):** worker crash ba timeout hole post jeno atke na thake, abar duplicate-o na hoy.

- Job shuru-te ekta atomic update: `UPDATE post_targets SET locked_at = now(), job_uuid = ? WHERE id = ? AND (locked_at IS NULL OR locked_at < now() - interval '10 min')`. Row update na hole onno worker kaj korche, job chere dey.
- Platform API call-er thik age `publish_started_at` set, success-er shathe shathe `external_post_id` save ar lock clear.
- `ReleaseStaleLocks` 10 minute-er beshi purono lock khuje: `publish_started_at` null hole API call hoyni, nirapode abar queue-te dey.
- `publish_started_at` set kintu `external_post_id` nei: platform post nite pare, abar na-o pare. Tokhon andhe retry na kore status `unknown` kori; jei platform-e recent post list kora jay, sekhane content mile dekhi, na pele user-ke "check korun" notification.
- Jei API idempotency key ba client reference ney, sekhane `job_uuid` pathabo.

**Pre-publish validation (composer-ei):** character limit (X 280), video duration, aspect ratio, Instagram-e media baddhotamulok, Pinterest-e board lagbe. Error user schedule korar shomoy-i dekhbe, publish-er shomoy na.

**Background job aro:** `RefreshExpiringTokens` (daily), `SyncPostMetrics` (published post-er 1h, 24h, 7d por), `SyncChannelMetrics` (daily), `ProcessMedia` (upload-er por FFmpeg variant), ReleaseStaleLocks (proti 5 minute), CleanupExpiredMedia (daily).

**Rate limit:** Redis-e per-channel counter (jemon Instagram 100/24h) rakhbo; limit-er kache gele composer-e warning.

## AI captions and Agent mode

AI duita stor-e: composer-e helper (caption, hashtag, rewrite, Bangla/English translate), ar Agent mode jekhane user shudhu goal dey ("protti shoptahe 3 ta post, notun product launch") ar agent baki kaj kore. Duitai `laravel/ai` SDK-r Agent class diye.

*Diagram: Agent plans and writes, but nothing publishes without approval (Agent mode loop · approval gate before publish)*

**Duita mode:**

- **Assistant (Phase 2):** agent plan ar draft banay, shob `pending_approval`-e jay. Manush approve korle schedule.
- **Autopilot (Phase 3):** admin chaile kichu channel-e auto-approve chalu korte pare, kintu daily cap ar kill switch shoho.

**Agent-er tools** (prottekta ekta PHP Tool class, workspace scope-er bhitore):

| Tool | Kaj | Permission |
| --- | --- | --- |
| `get_brand_profile` | Brand voice, audience, do/don't | Read |
| `get_analytics` | Recent post performance, best time | Read |
| `list_scheduled_posts` | Calendar-e ki ache, duplicate edate | Read |
| `generate_caption` | Platform-wise text (X 280 char, LinkedIn long) | Write draft |
| `generate_image` | AI image, media library-te save | Write draft |
| `create_draft_post` | Post + targets, status `pending_approval` | Write draft |
| `suggest_schedule_time` | Best-time data theke slot | Read |
| `request_approval` | Approver-ke notify | Notify |

**Guardrails:** agent kokhono sorasori publish tool pay na; workspace-er bahire data dekhte pare na; prottek run-e token budget ar max post shonkha; prottek step `agent_steps`-e log, jate user dekhte pare agent ki keno korlo; long run queue-te chole, Reverb diye progress live.

**Kill switch ar hard limit:** bug holeo agent jeno ekbare 50 ta post schedule na kore.

- Code-e constant `AGENT_MAX_POSTS_PER_DAY = 10` per workspace. Workspace setting (`agent_daily_cap`) er cheye kom korte pare, beshi na. Agent ba prompt ei limit bodlate pare na.
- Per channel-o cap (jemon din-e 3 ta), ar platform-er nijer limit (Instagram 100/24h) to achei. Kajer limit = egulor moddhe shobcheye chhotota.
- Limit check `create_draft_post` tool-er bhitore DB count diye, transaction + lock shoho; tai ekshathe onek tool call holeo count bhul hobe na.
- Ek run-e hothat onek post (jemon 5 minute-e 5 tar beshi) hole run nijei `paused`, admin-ke alert.
- Tin stor-er kill switch: workspace-er `agent_paused` toggle (UI-te ek click), puro system-er jonno env flag `AGENT_GLOBAL_DISABLE`, ar pause korle agent-er banano shob `scheduled` post `pending_approval`-e fire jay.

### Composer AI helper (built)

- **Actions:** brief theke caption, rewrite (tone: professional / casual / friendly / witty), platform limit-e shorten (X-e twitter-text weighted length), hashtag suggest, je kono bhashay translate, ar "All channels" theke prottek channel-er override-er jonno variant. Ek endpoint `POST /ai/compose` (JSON), shudhu suggestion ferot dey; user **Use** na korle post-er kichu bodlay na.
- **Limit-er guarantee:** model beshi lomba likhle server `TextFitter` diye word boundary-te kete `…` jog kore, PostValidator-er ek-i hisab-e (X: URL 23, emoji/CJK 2), tai shorten / variant shob shomoy limit-er moddhe.
- **Driver:** `AI_DRIVER=fake` (default; deterministic, network nei: test, e2e, local) ba `sdk` (`laravel/ai`; `AI_PROVIDER` = openai / anthropic / gemini, `AI_MODEL` khali = provider default, key `OPENAI_API_KEY` / `ANTHROPIC_API_KEY` / `GEMINI_API_KEY`). Config: `config/assistant.php`, `config/ai.php`.
- **Synchronous call:** AI call HTTP request-er bhitorei (timeout 30s), queue-te na: user uttor-er jonno opekkha kore, ar queue-only rule shudhu social platform API-r jonno.
- **Permission:** shudhu editContent role (owner / admin / editor); approver ar client 403. Rate limit per user per workspace (`AI_RATE_LIMIT_PER_MINUTE`, default 20). Workspace setting "AI features" (default on, owner/admin): off hole `/ai/compose` 403 ar composer-e AI panel lukano.
- **Brand profile:** workspace settings-e voice, audience, do / don't (`brand_profiles`); prompt-e shudhu current workspace-er brand ar channel. User text ar brand `<brief>`, `<text>`, `<brand>` tag-e, "data, instruction na" bole.
- **Privacy:** prompt ba AI-r uttor kothao log ba DB-te save hoy na; ledger-e shudhu action, model, provider, token, credit. Fail hole log-e shudhu workspace/user id, action ar exception class. **Privacy policy-te AI provider-er naam (OpenAI / Anthropic / Google Gemini) ar ki data pathano hoy ta likhte hobe.**

**Brand examples:** shudhu `voice` / `do_dont` text-er cheye ashol post-er udahoron model-ke onek bhalo style shekhay.

- Prottek channel-er sera 10 ta post `brand_examples`-e. Beche nebo engagement rate diye (engagement / reach), raw like diye na, jate boro audience-er post shubidha na pay.
- Platform-wise alada: LinkedIn-er lomba post X-er style noshto korbe.
- User nije post pin korte ba bad dite pare; pinned post auto-update-e soriye deya hoy na.
- Post text-er snapshot rakhi, karon ashol post platform theke delete hoye jete pare. Proti shoptahe `SyncPostMetrics`-er por list refresh.
- Notun workspace-e post na thakle user 3 to 5 ta udahoron paste korte pare.
- Agent `get_brand_profile` tool-e voice + oi channel-er examples pay; prompt-e bola thake style follow korte, copy na korte.

### Agent mode, Assistant (built)

- **Flow:** "Agent" page-e (owner / admin / editor; approver ar client 403) goal + alada "How many posts?" number (1 theke daily cap, default 3). Server shudhu ei number-i mane, goal parse kore na (UI English "N posts" pele default suggest kore). `POST /agent/runs` shudhu run banay ar `RunAgent` job-e pathay (queue `agent`, Horizon `supervisor-agent`); model kokhono HTTP-e call hoy na. Run page status endpoint poll kore (`agent.poll_seconds`), step log ar draft-er link dekhay.
- **Driver:** `AGENT_DRIVER=fake` (default `AI_DRIVER` follow kore; deterministic, network nei, exactly requested_posts ta draft) ba `sdk` (`laravel/ai` tool calling, `App\Ai\Agents\ContentAgent`). Prottek tool call `ToolBox` diye jay: kill switch, step limit (`agent.max_steps`, 30), token budget ar reserve kora credit check, tarpor `agent_steps`-e log.
- **Tools** (`app/Ai/Tools`, workspace-scoped): `get_brand_profile` (brand examples shoho), `get_analytics`, `get_best_times`, `list_scheduled_posts`, `generate_caption`, `create_draft_post`, `request_approval`. Publish / schedule tool nei. `create_draft_post` shob shomoy `pending_approval` (approval setting off thakleo), `PostWorkflow` diye jay na. Approval history-te submitter = Agent (`user_id` null), tai je run shuru koreche she-o approve korte pare.
- **Plan:** `config/plans.php` `agent.enabled` / `agent.token_budget`: free off (page-e upgrade message, POST 403), starter 20k, pro 40k, agency 80k token per run. Run shuru-te plan budget-er credit (ba mash-e baki joto, kom-e 4k token) reserve; shesh-e ashol token charge, baki ferot; kichu use na hole puro refund. Mid-run credit shesh hole run thame (`insufficient_credits`).
- **Limit:** `AgentLimits::MAX_POSTS_PER_DAY = 10` (code constant; `agent_daily_cap` shudhu komay). Channel-e din-e `agent.per_channel_daily_cap` (3) ba platform-er 24h limit, je chhoto. Count workspace row-e no-op write lock niye transaction-e, tai alada worker / run ekshathe call korleo 11 ta hoy na (Pest-e alada process diye test).
- **Anomaly** (5 min-e 5 post niyom bad): run requested + 2-er beshi draft banate gele, ek-i / prai ek-i text (normalized similarity ≥ 0.9) 2 bar-er beshi, ba ek channel-e ek-i suggested time-e 2 ta draft hole run `paused` ar owner / admin-ke `AgentAlert` notification.
- **Kill switch:** workspace settings-e "Pause the agent" (`agent_paused`) ar env `AGENT_GLOBAL_DISABLE`. Pause korle cholto run `cancelled`, approved / scheduled agent post abar `pending_approval`; pause thaka obosthay agent post approve hoy na (422) ar dispatcher-o skip kore.
- **Prompt injection:** goal escape kore `<goal>`-e, tool result JSON `<tool_result>`-e (`<` `>` escaped), instruction-e bola ei shob data, instruction na.
- **Brand examples:** `brand_examples` table; `brand-examples:refresh` proti Shombar 04:20 (engagement rate, 90 din, channel-e 10 ta); pinned / pasted (channel-e 5 ta) refresh-e thake, bad deya gulo ar ashe na. Workspace settings-e pin / bad / paste / refresh.
- **Privacy:** `agent_runs.goal`, `plan` ar `agent_steps` input / output workspace-er user-dekhte-paowa data (agent page-e). System log ar credit ledger-e egulo kokhono jay na (log-e shudhu id ar exception class). `agent:prune` protidin 90 diner purono step-er input / output muche dey; run summary thake. Crash kora run `agent:release-stale-runs` fail kore credit ferot dey.

## Team, roles and approval workflow

Workspace-e 5 ta role; approval on thakle editor ba Agent-er likha post approver-er OK chara schedule hobe na.

| Role | Ki korte pare |
| --- | --- |
| Owner | Sob, billing, workspace delete |
| Admin | Channel connect, member invite, settings, Agent mode chalu |
| Editor | Post likha, draft, approval-e pathano |
| Approver | Approve / reject / change chaoa, comment |
| Client (guest) | Shudhu nijer brand-er post dekha ar approve, login chara magic link diyeo |

**Post status flow:** `draft` theke `pending_approval`; approver approve korle `scheduled`, reject korle comment shoho abar `draft`; tarpor `publishing` theke `published` ba `failed`. Approved post edit korle abar `pending_approval`.

**Extra:** per-workspace setting (approval lagbe kina, kon channel-e), Reverb + email notification, post-e internal comment thread, ar sob action-er audit log.

## Analytics dashboard

Platform API theke metric snapshot niye nijer DB-te rakhbo, tai dashboard fast hobe ar trend dekhano jabe.

- **Overview:** total reach, impressions, engagement rate, follower growth; channel ba date range diye filter.
- **Post performance:** top post, platform-wise compare, content type (image / video / carousel) onujayi.
- **Best time to post:** nijer post-er engagement by hour x weekday heatmap; ei data Agent-o use korbe.
- **Reports:** PDF/CSV export, schedule kore client-ke email (agency feature).
- **AI insight (Phase 3):** "ei mash-e video post 2x beshi reach peyeche" type summary.

Metric availability platform-bhede alada (jemon X-e read call-e credit khoroch hoy), tai sync frequency plan-onujayi limit korbo.

### Reports (CSV, PDF, scheduled email)

- **CSV:** dashboard-er filter (range + channel) onujayi post-wise row, user-er timezone-e date. Stream hoy (500 kore chunk), shuru-te UTF-8 BOM; `=`, `+`, `-`, `@`, tab diye shuru howa cell-er age `'` (CSV injection).
- **PDF:** KPI (nyajjo previous period tulona), reach trend (server-e banano SVG), top post, platform, heatmap + best time, content type, workspace naam/logo. Queue job (`reports` queue) media disk-e save kore; download link signed, 7 din, ar shudhu oi workspace-er member (onno workspace ba remove hoya member 403). Shesh hole requester notification pay.
- **Scheduled email (Pro/Agency):** weekly (workspace setting-e week shuru saturday/sunday/monday; default owner-er timezone theke) ba monthly (1 tarikh), owner-er timezone-e 9 AM. Shudhu member recipient (client shoho), period key diye idempotent, pratyek recipient-ke ekbar-i. Mail-e "Manage email notifications" footer ar signed unsubscribe link (List-Unsubscribe one-click shoho).
- **Free plan:** PDF footer-e chhoto "Made with SocialFlow" link.

**PDF engine:** dompdf baad, karon HarfBuzz shaping nei, tai Bangla juktakkhor (ক্ষ, ন্ত্র) bhenge jay. Chromium (HarfBuzz) diye render: `REPORTS_PDF_DRIVER=chrome` (local Chrome, DevTools pipe diye) ba `gotenberg` (production-e recommended).

| Option | Bhalo | Kharap |
| --- | --- | --- |
| Gotenberg (production) | Worker-e Chrome lage na, alada container, memory limit deya jay | Ekta extra service chalate hoy |
| Local Chrome (dev/CI/chhoto server) | Kono extra service na | Worker image-e Chromium lagbe, memory beshi |
| Browsershot | Shohoj API | Worker-e Node + Puppeteer + Chrome sob lagbe |
| dompdf | Pure PHP | Complex script shaping nei: Bangla/Devanagari/Arabic bhul |

**Font:** Instrument Sans, Hind Siliguri, tarpor Noto Sans Arabic / Hebrew / Devanagari / Thai / Noto Sans / JP / SC / KR (app UI-teo ek-i stack). `php artisan reports:fonts` `@fontsource` theke `resources/fonts/report/`-e copy kore (commit kora, production-e node_modules lage na). Report-e je character ache, shudhu sei subset-er font data: URI hishebe embed hoy; Chrome abar subset kore. Latin-only report kono CJK font embed kore na (~80 KB); 6 ta script-er report ~125 KB. UI-te CJK font CSS alada lazy chunk, CJK text dekha gele tobei load hoy.

**Render security:** JavaScript bondho (`--blink-settings=scriptEnabled=false` + DevTools `Emulation.setScriptExecutionDisabled`), network bondho (host resolver `~NOTFOUND`, mora proxy `127.0.0.1:9` loopback shoho, DevTools `Fetch` diye document chara sob request fail), page-e CSP `default-src 'none'; img-src data:; font-src data:`. Template-e user input shob shomoy escaped.

**Reports: production deploy**

- `REPORTS_PDF_DRIVER=gotenberg`, `GOTENBERG_URL=http://gotenberg:3000`. Container (public na, memory limit ~1 GB):
  `gotenberg/gotenberg:8 gotenberg --api-timeout=60s --chromium-disable-javascript=true --chromium-allow-list='^(data:|file:///tmp/.*index\.html$)' --chromium-deny-list='^(file|https?|ftp|wss?):'`
- Ba local Chrome: worker image-e `chromium` (ar `fonts-noto-core`), `REPORTS_CHROME_PATH` set.
- Horizon `supervisor-reports` (`reports` queue, timeout 180, prod-e 2 process). Scheduler: `reports:dispatch-due` proti 15 minute, `reports:prune` daily.
- Media disk (R2) web ar worker duitar-i dorkar. `APP_URL` absolute hote hobe (mail-er link, List-Unsubscribe).

## Security, compliance and billing

- **Token:** OAuth token Laravel `encrypted` cast-e, APP\_KEY rotation plan, log-e kokhono token na.
- **Tenant isolation:** sob query-te workspace global scope + Policy; feature test diye cross-tenant leak check.
- **Auth:** 2FA (Laravel Fortify), session management, API-r jonno Sanctum token.
- **AI provider:** privacy policy-te AI provider-er naam (OpenAI / Anthropic / Google Gemini) jog korte hobe; composer AI user chaile tobei post text provider-e pathay, prompt / uttor save kori na.
- **App review-er jonno dorkar:** privacy policy, terms, data deletion URL (Meta-r jonno baddhotamulok), registered company (LinkedIn), demo video prottek platform-er jonno.
- **Platform policy:** TikTok-er required posting UX (privacy setting, music consent) composer-e banate hobe; spam ba bulk duplicate post block.
- **Backup:** daily DB backup, S3 versioning.
- **Billing:** plan = channel count + user count + AI credit. Stripe international, SSLCommerz/bKash Bangladesh-er jonno. AI usage `agent_runs.cost_tokens` diye meter.

**Monthly AI credits:** text ar image-er alada bucket, karon image generation onek dami. Nicher shonkha prostab; launch-er age model pricing dekhe thik korte hobe.

| Plan | Text credit / month | Image credit / month | Unused media delete |
| --- | --- | --- | --- |
| Free | 50 | 5 | 7 din |
| Starter | 500 | 30 | 30 din |
| Pro | 2,000 | 150 | 30 din |
| Agency | 10,000 | 500 | 30 din |

- 1 text credit = mota-muti 1,000 token (input + output); dami model-e multiplier (jemon 3x). 1 image credit = 1 ta image (Flux ba DALL-E), HD hole 2.
- AI call-er age credit **reserve**, success hole **charge**, fail hole **refund**; shob `ai_credit_ledger`-e. Tai ekshathe onek request-eo balance negative hoy na.
- Balance shesh hole AI button-e upgrade ba add-on credit kenar option; scheduled post publish thamano hoy na.
- Mash-er shurute `ai_credit_balances` notun row; unused credit carry over hoy na.
- **Implementation (`App\Services\Ai\AiCredits`):**
  - Period = UTC calendar month. Row first use-e ba `ai:credits:rollover` (1 tarikh 00:05 UTC) diye toiri; `insertOrIgnore` + unique (workspace, period_start), tai idempotent. Limit current plan theke (`config/plans.php` `ai.text_credits` / `ai.image_credits`, `PlanLimits`), upgrade shathe shathe lage.
  - **Reserve:** ekta conditional UPDATE (`used + reserved + n <= limit`), tai ekshathe duita request 1 credit-er jonno elo-o ekta-i chole. Estimate = input UTF-8 byte / `bytes_per_token` (2; Bangla / Hindi / CJK kom estimate hoy na) + action-er max output token.
  - **Charge:** asol token × model multiplier / 1,000, reserve-e cap na. Reserve-er beshi hole puro charge; `used` limit chhariye jete pare, tokhon porer reserve fail. UI / API-te remaining kokhono negative na (0).
  - **Refund:** provider error ba khali uttor-e. Crash hole `ai:release-stale-reservations` (proti 5 minute) 10 minute-er purono reservation refund kore.
  - Image bucket ekhon shudhu data model-e (`image_credits_*`); image generation pore.
  - Credit shesh hole composer-e "0 AI credits left" + upgrade link (`PLANS_UPGRADE_URL`, the billing page; billing owner only). Publish pipeline credit dekhe na.

### Billing (Stripe, Laravel Cashier)

Billing is per workspace: the workspace is the Stripe customer (Cashier's `Billable` on `Workspace`) and its billing owner is `workspaces.owner_id`. Plans are `free`, `starter`, `pro` and `agency`; their limits stay in `config/plans.php` (read through `PlanLimits`), and `config/billing.php` maps each paid plan's monthly and yearly Stripe Price ID (env) to it. SSLCommerz / bKash is not built yet.

- **No card form of our own.** A new subscription goes through Stripe Checkout; changing the plan of an existing subscription opens the Customer Portal's "confirm plan change" flow (Stripe shows the proration and handles card authentication). Card, cancellation, invoices and tax IDs are in the Customer Portal.
- **Billing page** (`/billing`, `BillingController`): the billing owner only (`WorkspacePolicy::manageBilling`); other owners, admins and everyone else get 403. It shows the plan and its status (trial, active, cancelling, payment overdue), usage (seats, clients, AI credits) and the plan cards. Every "Upgrade" link (`PlanLimits::upgradeUrl`, `PLANS_UPGRADE_URL`, default `/billing`) points here, but only for the billing owner (`upgradeUrlFor()`); other users are asked to contact the owner.
- **Webhook** (`POST /stripe/webhook`, `StripeWebhookController`): signature checked by `VerifyStripeSignature`; a bad or missing signature, or no configured secret, is a 400. The event ID goes into `stripe_webhook_events` in the same transaction as its effects, so a repeat delivery changes nothing; a failure rolls back and Stripe retries. A subscription event older than the last one applied to that subscription (`subscriptions.stripe_event_at`) is skipped. Handled: `customer.subscription.created|updated|deleted`, `invoice.payment_failed`, `invoice.paid`, `customer.updated` and `payment_method.attached` (the last two, and `invoice.paid`, clear the "add your payment method" banner after an ownership transfer).
- **Plan sync** (`App\Services\Billing\BillingSync`, the only place that sets the plan from billing): a valid subscription (active, trialing, or cancelled but paid until its period end) gives its price's plan; every limit follows because everything reads `PlanLimits`, and the AI credit balance is refreshed at once, so an upgrade's credits are usable right away. An unknown price never throws: the workspace gets free, the billing owner gets one notification, and a warning with only the workspace ID and price ID is logged. Only billing events call it, so a workspace that never touched Stripe keeps a plan set by hand.
- **Downgrade:** posts, members and clients stay; only new work beyond the limits stops (invitations 422, Agent mode 403 on free, scheduled reports 422 off Pro / Agency).
- **Channel limits** (`max_channels`: free 3, starter 10, pro 25, agency unlimited): connecting a new channel at the limit is 422 (OAuth callback, fake mode included); reconnecting an existing one always works. After a downgrade the channels beyond the limit are **locked**, computed on read by `PlanLimits::lockedChannelIds()` (nothing stored, nothing deleted, so an upgrade unlocks at once): the billing owner's picks on the billing page (`channels.keep_active`) stay active first, then the oldest. A locked channel takes no new schedule / queue / publish-now / approval / reschedule (422) and no agent drafts; the dispatcher (and, as a backstop, `PublishToChannel`) fails its scheduled posts with "Channel locked by plan" without calling the platform; `metrics:dispatch-due`, `metrics:sync-channels` and `brand-examples:refresh` skip it (stored metrics and examples stay on the dashboard). Instead of a notification per post, the billing owner gets one Billing digest a day (`SendChannelLockDigest`).
- **Failed payment:** the paid plan stays for a grace period (`BILLING_GRACE_DAYS`, 7) and the billing owner gets a bell notification and an email (billing mail can't be turned off). `billing:expire-grace` (hourly) then moves the workspace to free and tells the owner. A paid invoice clears it and brings the plan back, also after the drop.
- **Trial:** a user's first own workspace gets Pro for 14 days without a card (`config/billing.php` `trial`; once per user, `users.trial_used_at`). `billing:expire-trials` (hourly) reminds the owner 3 days before the end and then moves it to free unless a subscription took over.
- **Tax:** `Cashier::calculateTaxes()` (Stripe Tax) with tax ID collection, required billing address and the customer's name and address saved from Checkout, so invoices carry the business name, address and VAT ID.
- **Tests:** `BILLING_DRIVER=fake` (`FakeBillingGateway`) returns Stripe-shaped Checkout / Portal URLs without network; webhook tests sign events locally with the test secret.

**Billing: production setup**

- Env: `BILLING_DRIVER=stripe`, `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_{STARTER,PRO,AGENCY}_{MONTHLY,YEARLY}`; optional `BILLING_GRACE_DAYS`, `BILLING_TRIAL_DAYS`, `BILLING_TAX`. The prices shown on the billing page are in `config/billing.php` `display`; keep them in step with Stripe.
- Stripe webhook endpoint `https://<app>/stripe/webhook` with the events above.
- Customer Portal: allow updating payment methods, cancelling, invoice history, tax IDs, and switching between the six prices (needed for the plan change flow).
- Stripe Tax: register where you collect tax; products need a tax code.
- Smart Retries: after the last retry, cancel the subscription (the app has already moved the workspace to free after the grace period).

**Unused media cleanup:** upload-er shomoy `expires_at = now() + plan-er din`.

- Media kono `scheduled` ba `published` post-e attach hole `expires_at = null` (r kokhono auto-delete na).
- Shudhu draft-e thakle draft edit korle meyad abar bare; kono post-e na thakle meyad shesh-e delete.
- `CleanupExpiredMedia` delete-er 2 din age user-ke notification dey, tarpor R2 theke original + variant duitai muchhe DB row soft delete kore.
- Delete-er age `media_post`-e reference abar check, jate scheduled post-er media bhule na mucche.
- Variant (WebP thumb/large) shudhu preview-r jonno; publish shob shomoy original file diye.

## Deploy, privacy and data deletion

**Deploy** (step by step in `docs/DEPLOY.md`; server files in `deploy/`): Forge + Ubuntu 24.04, PHP 8.3 (`bcmath pdo_pgsql redis gd intl`), PostgreSQL 16, Redis, one Horizon daemon for every queue, the scheduler cron, a Reverb daemon behind Nginx, a private Gotenberg in Docker (127.0.0.1 only, JavaScript off, allow / deny list), ffmpeg, R2, Postmark (SMTP) and Sentry.

- **Two Redis queue connections.** A job running past its connection's `retry_after` is picked up a second time. `redis` (`retry_after` 150 s) carries `default`, `publish-*` (120 s) and `metrics-*`; `redis-long` (`retry_after` `AGENT_MAX_RUN_MINUTES*60+90`) carries `media` (320 s), `reports` (180 s) and `agent` (930 s). Long jobs use the `RunsLong` trait. `HorizonConfigTest` fails if a timeout reaches its `retry_after`. The Horizon daemon's `stopwaitsecs` (960) is longer than an agent run, so a deploy lets it finish. The `/horizon` dashboard is open outside `local` only to the verified emails in `HORIZON_ADMIN_EMAILS` (comma separated, case-insensitive; empty = nobody).
- **`php artisan app:doctor`** (`App\Support\Doctor\Doctor`): a pass / warn / fail table, exit code 1 on any failure, `--json`, `--skip=`. It checks PHP extensions, `APP_KEY`, `APP_DEBUG=false`, `APP_URL` on https, DB, Redis, a media disk write / read / delete, ffmpeg / ffprobe, Gotenberg `/health` (or the Chrome binary), the mail config, Horizon running, the scheduler heartbeat (cache key written every minute) and the Sentry DSN (warning only). Problems that only matter on a server fail on production / staging and warn elsewhere. The deploy script runs it with `--skip=horizon,scheduler`.
- **`GET /up`** (`HealthController`): `select 1` + Redis `PING`, 200 `{"status":"ok"}` or 503 with per-check `ok` / `fail`; no versions, hosts or error text, `Cache-Control: no-store`.
- **Hardening** (`config/security.php`): `ForceHttps` (301 for GET / HEAD, 403 otherwise, `/up` exempt) and `URL::forceHttps()` in production / staging; `TRUSTED_PROXIES`; secure session cookie by default on servers. `SecurityHeaders`: `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, HSTS (https only), and a nonce CSP (`script-src 'self' 'nonce-…'`; images / video from `'self'`, `data:`, `blob:` and the R2 endpoint only; `connect-src` adds Reverb; `form-action` adds Stripe Checkout / Portal; `CSP_REPORT_ONLY` for a trial). `StagingGuard`: `X-Robots-Tag: noindex` + robots meta when `APP_NOINDEX` (default on staging) and optional HTTP basic auth (`STAGING_BASIC_AUTH_*`, constant-time compare) except `/up`, `/stripe/webhook` and `/meta/data-deletion`.
- **Sentry** (`sentry/sentry-laravel`): `send_default_pii` off, tracing off by default, SQL bindings / cache / HTTP client / AI breadcrumbs off. `App\Support\SentryScrubber` runs on every event, transaction and breadcrumb: the request keeps method, path and a few safe headers; the user keeps only `id`; keys like content, prompt, brief, body, token, password, email are dropped; messages lose SQL, emails, query strings, tokens and long quoted text. No post content or prompt ever reaches Sentry.

**Channel avatars** are stored by us, so the CSP never lists a social CDN. Connect / reconnect saves the platform's URL in `channels.avatar_source_url` (hidden from the browser) and queues `StoreChannelAvatar` (`media` queue). `AvatarFetcher`: https on port 443 only, no credentials in the URL; DNS is resolved **once** per hop through `HostResolver` and every address must be public (`PublicAddress`: private, loopback, link-local, CGNAT, multicast, reserved, IPv4-mapped); the connection is **pinned** to that address with `CURLOPT_RESOLVE`, so a DNS rebind between the check and the download can't move it; no proxy; redirects followed by hand (2 at most, each re-resolved, re-checked and re-pinned); 5 s timeout; 2 MB cap (Content-Length and streamed bytes); type sniffed from the bytes (JPEG / PNG / WebP / GIF only, the header is not trusted); re-encoded to a 256×256 WebP (drops EXIF and polyglots). The file goes to the media disk at `avatars/{workspace}/{channel}-{hash}.webp`, the old one is deleted, and `GET /channels/{channel}/avatar` serves it (workspace members only, private cache, ETag). When the download is refused the last good copy stays; without one the UI shows initials. `channels:refresh-avatars` re-fetches weekly.

**Legal pages** (public, English, Inertia `legal/*`): `/privacy`, `/terms`, `/data-deletion`, `/cookies`. They are **templates**: `[COMPANY NAME]`, `[ADDRESS]`, `[CONTACT EMAIL]` placeholders and a banner saying a lawyer must review them before launch. The privacy policy names every processor and what it receives: OpenAI / Anthropic / Google Gemini (only text the user sends to the AI features), Stripe, Cloudflare R2, Postmark, Sentry (no content) and the hosting provider. Only strictly necessary cookies are used (session, XSRF, appearance, sidebar), so a dismissible notice is enough, with no consent banner. Linked from the welcome footer and the register page.

**Account and workspace deletion** (immediate, no grace period):

- **Workspace** (`DELETE /workspace`, billing owner only): password + the workspace name typed exactly. `WorkspaceEraser` cancels the Stripe subscription now, collects every stored file (media originals and variants, reports, the report logo, channel avatars), deletes the workspace row (foreign keys cascade to channels and their tokens, posts, targets, metrics, approvals, comments, agent data, credits and notifications) and queues `DeleteStoredFiles`. The owner gets a confirmation email and lands in their next workspace.
- **Ownership transfer** (`POST /workspace/transfer`, billing owner, password): to an owner or admin of the workspace. `TransferBillingOwner` syncs the Stripe customer's email to the new owner, **detaches the previous owner's saved payment methods**, and stores `workspaces.payment_method_due_at` = the next renewal. The new owner gets a bell + email ("add your payment method before {date}") and a banner on the billing page until `payment_method.attached`, `customer.updated` with a default payment method, or `invoice.paid` arrives. No card by the renewal → the existing failed payment → grace → free flow.
- **Account** (`DELETE /settings/profile`): password + `DELETE` typed. Blocked while the user is the billing owner of any workspace (the page lists them with a link to the danger zone). `AccountEraser` removes their memberships, pending invitations, notifications, sessions, password reset tokens and export files, then the user; posts and media they made stay in the workspace with the author cleared. A confirmation email goes to the old address.

**Data export** (`POST /settings/data-export`, 3 per hour): `BuildDataExport` (`reports` queue) writes a zip to the media disk at `exports/{user}/{uuid}.zip` with the user's **own** data: profile, memberships, posts they wrote (with targets), their comments, approvals, uploads (metadata + signed links), agent runs, AI usage and notifications. Never tokens, passwords, 2FA secrets or other members' content. The user gets a bell + email with a signed link that works for 7 days and only for them. `exports:prune` (daily) deletes expired exports and stuck ones.

**Meta data deletion callback** (`POST /meta/data-deletion`, no session or CSRF): the `signed_request` is verified with `META_APP_SECRET` (base64url, HMAC-SHA256, `hash_equals`, algorithm must be `HMAC-SHA256`; anything else is 400). A `data_deletion_requests` row stores an HMAC of the Meta user ID (never the ID itself) and a 20-character confirmation code; `ProcessMetaDataDeletion` deletes the Facebook and Instagram channels whose `channels.provider_user_id` matches, with their avatar files. The SocialFlow account and its other channels stay. The answer is `{"url": "/data-deletion/status/{code}", "confirmation_code": "{code}"}`; the public status page shows only the status and dates.

## Super-admin panel

An internal panel for the SocialFlow team (support and operations), not for customers. Custom Inertia + React pages (`resources/js/pages/admin`, own `admin-layout`, same CSP and UI as the app; Filament was not used: a second stack, CSP nonce work and no shared banner).

- **Access:** not a workspace role. `SUPER_ADMIN_EMAILS` (comma separated, case-insensitive) + verified email + **2FA confirmed** (`App\Support\SuperAdmins`), optional `ADMIN_IP_ALLOWLIST` (IPs / CIDRs). `routes/admin.php`: prefix `/admin`, outside the `workspace` middleware. `EnsureSuperAdmin` answers **404** to everyone else, guests included (no login redirect), and also while impersonating.
- **Audit log** (`admin_audit_logs`, `AdminAudit`): every action writes one row (admin id + email, action, subject type / id / label, reason, metadata, IP, user agent, time) **in the same transaction** as its effect. Append-only (the model throws on update / delete); metadata holds ids and settings, never content or tokens. Every action needs a reason (`AdminActionRequest`, 5 to 1,000 characters; 422 without). Page: `/admin/audit-log`, filters by admin, action and subject.
- **Dashboard:** signups 7 / 30 days, active workspaces (a post or a member login in 30 days), workspaces per plan, running trials, overrides, suspended, today's published / failed / unknown targets, this month's AI credits (and bonus), queue size per Horizon queue, link to `/horizon`.
- **Users:** search (email / name), detail (workspaces with role and billing owner, 2FA, verified, last login and IP from the `Login` listener). Actions: resend verification, suspend (`suspended_at`; database sessions deleted, remember token rotated, `EnsureUserNotSuspended` logs out any other live session, login refused in `Fortify::authenticateUsing`), unsuspend, delete (`AccountEraser`, so billing owners still get 422). A super admin can't be suspended or deleted from the panel.
- **Workspaces:** search (name / slug / owner email), detail (plan, override, subscription, trial, grace, members / clients / channels, usage, last 10 failed targets without content). Channels are read with explicit columns: tokens never leave the database.
  - **Plan override** ("comp Pro until a date"): `BillingSync::overridePlan()`; `resolve()` returns the override first while `plan_override_ends_at` is in the future, so webhooks don't undo it and limits / AI credits follow at once. `admin:expire-plan-overrides` (hourly) ends it and recomputes: subscription, trial, then the plan that was **set by hand** before the override (`plan_before_override`, only when no billing was behind it), then free.
  - **Extend trial** (1 to 90 days, from the current end or today), **AI credit bonus** (`ai_credit_balances.text_credits_bonus`, this month only, added to the plan limit), **pause / resume agent** (`AgentKillSwitch`), **delete** (`WorkspaceEraser`).
  - **Suspend** (`suspended_at`, `WorkspaceSuspension`): the dispatcher leaves due posts `scheduled`; a `PublishToChannel` already queued puts its target back to `pending` (post back to `scheduled`) without calling the platform; the kill switch reads it (`STOP_SUSPENDED`: no new runs, 423; running runs cancelled); schedule / publish now / reschedule / approve are 422; drafts and all data stay; members see a banner. **Unsuspend:** scheduled posts overdue by more than `admin.stale_after_hours` (6) go back to `draft` and the owner gets one notification ("N posts missed… reschedule them"); the rest publish normally.
- **Impersonation** ("View as user", `Impersonation`, `HandleImpersonation`): needs a reason; never another super admin or a suspended user; the session is regenerated on start, exit and timeout; ends on its own after 30 minutes (`admin.impersonation_minutes`); logout = exit. A red banner "Viewing as X · Read-only / Write mode — Exit" on every app page.
  - **Read-only by default:** every non-GET request is 403 except exit, logout and "Enable write mode".
  - **Write mode:** a separate action with a new reason (`user.impersonate.write_enabled`), for the rest of the session; every successful write gets a `user.impersonate.request` row (route name, method, route ids, status; never the body).
  - **Always blocked**, write mode too: billing, password / 2FA / passkeys / password confirm, profile change, data export, account and workspace deletion, ownership transfer; and `/admin` itself (404).
- **Privacy:** channel tokens are never shown. Post content is not on any admin page; "Show content" on a failed post is a separate POST with a reason (`post.view_content`).
- **Tests:** `tests/Feature/Admin/*` (access 404s, 2FA, IP allowlist, every action's audit row and its 422 without a reason, impersonation read-only / write mode / block list / timeout / session regeneration, override expiry, suspend / unsuspend, privacy, dashboard counts); e2e `tests/e2e/admin.spec.ts` (2FA login, workspace search, plan override, audit log).

## Landing, pricing and onboarding

The public front door and the first steps of a new workspace.

- **Landing `/`** (`Marketing\HomeController`, `pages/welcome.tsx`, `layouts/public-layout.tsx`): hero, features (scheduling + calendar, approvals + client role, analytics + PDF reports, AI assistant + Agent, multi-language posts), "How it works" in 3 steps, FAQ (native `<details>`), footer with the legal links. Light / dark / system toggle, mobile first. No chart library, no Echo, no images but inline SVG; the app shell layouts load only on pages that use them (`lib/lazy-layout.tsx`, `App\Support\PageLayouts` for the modulepreload).
  - **Only true claims.** No testimonials, logos, user counts, ratings or `aggregateRating`, on the page or in JSON-LD (tested with word-boundary patterns). Platforms are named only when the live driver has a provider for them (`App\Support\LivePlatforms`, `social.providers`); with the fake driver the page says "your social channels… Coming soon". "Multi-language" means the AI writes and translates posts and the PDF reports render every script; the app UI is English for now, and the copy says so.
- **Pricing `/pricing`** (`PricingController`, `pages/pricing.tsx`): every price and limit comes from `config/plans.php` and `config/billing.php` through `App\Services\Billing\PlanCatalog` (also used by the billing page). Monthly / yearly radio group (`?interval=yearly`, arrow keys), yearly per-month price and saving computed on the server, "Start free trial" from `billing.trial` (plan, days), comparison table, pricing FAQ. A price without a Stripe price ID shows as unavailable; `null` limits show "Unlimited".
- **SEO:** `App\Support\Seo::for()` gives title, description, canonical (`APP_URL` + path, no query), Open Graph and Twitter card (`public/og-image.png`, 1200×630, from `scripts/og-image.html`). No SSR, so `app.blade.php` renders the tags on the server (`data-inertia` keys match `components/seo-head.tsx`, so the client doesn't duplicate them) plus JSON-LD (Organization, SoftwareApplication with offers, FAQPage). Covers `/`, `/pricing`, the legal pages (`LegalPageController`) and the data deletion status page (noindex). `GET /sitemap.xml` and `GET /robots.txt` (`RobotsController`; `Disallow: /` when `APP_NOINDEX` / staging; otherwise only user app paths; `/admin` is never listed, it stays hidden behind its 404).
- **Lighthouse:** `npm run build && npm run lighthouse` (`scripts/lighthouse.mjs`) checks `/` and `/pricing`, mobile and desktop, behind a gzip proxy that stands in for production Nginx; fails under 90 for performance or accessibility. Lighthouse runs through `npx` (not a dependency: its dependency tree has npm advisories). Reports in `test-results/lighthouse/`.
- **Translation-ready:** every new string goes through `__()` (PHP) or `t()` (`resources/js/lib/i18n.ts`); keys are the English text, `:name` placeholders like Laravel. `SetLocale` picks the `locale` cookie, then `Accept-Language`, within `APP_LOCALES` (default `en`). A language is added with `lang/xx.json` and `APP_LOCALES=en,xx`. Pages from before this feature are not converted yet.
- **Onboarding checklist** (`App\Services\Onboarding\Onboarding`, `components/onboarding/checklist-card.tsx`, top of the dashboard): workspace name + timezone (inline form; the timezone is the user's `users.timezone`), first channel, brand profile (optional), first post (`/posts/create?ai=1` opens the AI brief), teammate or client invite (optional). Progress lives on `workspaces.onboarding` (`steps`, `skipped`, `dismissed_at`); steps tick themselves from the data and stay ticked (saved under a row lock). The card hides when every step is done or skipped, or when dismissed; only owners and admins see it or act on it. Workspaces from before this feature were backfilled as dismissed.
- **Empty states** (`components/empty-state.tsx`): posts (first post / no match), calendar (connect a channel, then schedule), media (upload), dashboard analytics (connect a channel / publish a first post), agent (write a goal). They explain the next step and offer a button instead of an empty table.
- **Emails:** `WelcomeNotification` once at sign-up (`SendWelcomeEmail` on `Registered`, claimed with `users.welcome_sent_at`), with the getting-started link. `TipsNotification` once on day 3 of the trial (`onboarding:send-tips`, hourly; claimed with `users.tips_sent_at`; verified, not suspended, trial still running), with tips for the steps still open; it follows the `tips` notification preference and carries a signed unsubscribe link plus `List-Unsubscribe` / one-click headers (`EmailUnsubscribeController`, generic for any optional notification type).
- **Activation** (super-admin dashboard, `AdminStats::activation()`): of the workspaces created 7 to 37 days ago, the share that connected a channel and created a first post within 7 days of creation (also each on its own). Deleted channels or posts slightly undercount.
- **Tests:** `tests/Feature/Marketing/*` (SEO tags, JSON-LD, sitemap, robots, no social proof, platforms, pricing = config), `tests/Feature/Onboarding/*` (steps, skip, dismiss, roles, tenant isolation, emails once, preference, unsubscribe, empty-state props), `AdminDashboardTest` (activation); e2e `marketing.spec.ts` (landing, theme toggle, mobile, pricing toggle against config, screenshots in `docs/screenshots/`) and `onboarding.spec.ts` (register → verify → checklist → steps → dismiss).

## Roadmap

Ek jon full-time Laravel developer hole MVP mota-muti 3 mash, Agent autopilot porjonto 8 mash; app review deri hole timeline pichabe.

*Diagram: MVP in 3 months, Agent autopilot by month 8 (roadmap · 4 phases, 2 gates (ek jon full-stack developer dhore))*

Private beta-r agoi Meta ar LinkedIn approval lagbe, tai Month 1-ei privacy policy, demo video ar company verification shuru korte hobe.

**Prothom shoptaher kaj:**

1. `laravel new` (React starter kit), PostgreSQL, Redis, Horizon setup.
2. Workspaces, roles ar `channels` migration.
3. `Provider` interface + Facebook Page provider diye prothom end-to-end publish.
4. Meta developer app khula, Business Verification shuru.

## Monthly cost estimate and risks

Shuru-te (100 jon user porjonto) masik khoroch mota-muti $60 theke $150; boro khoroch AI ar X API. Ei shonkha estimate, launch-er age provider pricing abar check korun.

| Item | Approx / month | Note |
| --- | --- | --- |
| VPS (app + worker), 4 GB | $20 to $40 | Forge/Laravel Cloud fee alada |
| Managed PostgreSQL + Redis | $15 to $40 |  |
| S3 / R2 storage | $5 to $15 | R2-te egress free |
| AI API | $20 to $50+ | Usage-based; user plan-e credit limit |
| X API | Usage-based | 1,000 link-wala post = \~$200; link-chara $15 |
| Domain, email (Postmark/SES) | $5 to $10 |  |

**Risk ar mitigation:**

- **App review reject ba deri:** prothom mash-ei apply, demo video ready, MVP-te Meta + LinkedIn diye launch.
- **API change (X pricing, Meta version):** Provider abstraction, version pin, changelog monitor.
- **Token expire / disconnect:** auto refresh + reconnect notification.
- **Agent bhul ba spam post korle:** approval gate default on, daily post cap, kill switch.
- **X link post khoroch:** link-wala post-er cost plan-e dhore nite hobe ba link reply-te deya option.
