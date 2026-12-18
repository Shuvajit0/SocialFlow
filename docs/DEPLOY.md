# Deploying SocialFlow (Forge + Ubuntu VPS)

This guide sets up a **staging** server from scratch. Production follows the
same steps; the differences are listed in [Production differences](#14-production-differences).

Everything the server runs lives in this repository:

| File | What it is |
| --- | --- |
| `deploy/forge-deploy.sh` | Forge deploy script |
| `deploy/env.staging.example` | Every environment variable, grouped and commented |
| `deploy/supervisor/horizon.conf` | Horizon daemon (all queues) |
| `deploy/supervisor/reverb.conf` | Reverb websocket daemon |
| `deploy/nginx/reverb.conf` | Nginx websocket proxy snippet |
| `deploy/nginx/compression.conf` | Nginx gzip for HTML, CSS, JS, JSON, SVG and XML |
| `deploy/nginx/brotli.conf` | Nginx brotli, the same types (only with the ngx_brotli module) |
| `deploy/nginx/fastcgi-buffers.conf` | PHP-FPM response buffers (avoids 502 "upstream sent too big header") |
| `deploy/cron` | Scheduler cron line |
| `deploy/gotenberg/docker-compose.yml` | Private Gotenberg for PDF reports |

The final check after every step is `php artisan app:doctor` (a pass/fail
table, exit code 1 on any failure) and `https://<host>/up`.

---

## 1. Accounts to open first

You need these before you start. Use test or sandbox mode on staging.

| Service | Used for | What you need from it |
| --- | --- | --- |
| Laravel Forge + a VPS provider | Server management | A server (step 2) |
| Cloudflare R2 | Media, reports, avatars, data exports | Bucket, access key, endpoint |
| Postmark | Transactional mail | Server API token, verified sender domain |
| Stripe (test mode) | Billing | Keys, webhook secret, price IDs |
| Sentry | Error reports (no personal data) | Laravel project DSN |
| OpenAI / Anthropic / Google | AI writer and agent | One API key |
| Meta for Developers | Facebook / Instagram app | App secret, data deletion URL |

## 2. Server

In Forge: **Create Server**.

- **Ubuntu 24.04 LTS**, at least 2 vCPU / 4 GB RAM. Gotenberg (Chromium)
  takes up to 1 GB, and ffmpeg and the agent are memory-heavy.
- PHP **8.3**.
- Database: **PostgreSQL 16**. On Forge, choose Postgres when creating the
  server; a managed Postgres 16 works too.
- Forge installs Redis, Nginx, Supervisor and Node.

### PHP extensions

The app needs `bcmath pdo_pgsql redis gd intl` (plus the defaults: `mbstring
openssl curl zip fileinfo xml`). Forge's PHP 8.3 has most of them; make sure:

```bash
sudo apt-get update
```

```bash
sudo apt-get install -y php8.3-bcmath php8.3-pgsql php8.3-redis php8.3-gd php8.3-intl php8.3-zip
```

```bash
php -m | grep -Ei 'bcmath|pdo_pgsql|redis|gd|intl|zip'
```

```bash
sudo service php8.3-fpm restart
```

### ffmpeg

Video thumbnails and duration checks:

```bash
sudo apt-get install -y ffmpeg
```

```bash
ffmpeg -version && ffprobe -version
```

### Docker (for Gotenberg)

```bash
curl -fsSL https://get.docker.com | sudo sh
```

### Firewall

Forge opens 22, 80 and 443 only. Keep it that way: Postgres (5432), Redis
(6379), Reverb (8080) and Gotenberg (3000) listen on `127.0.0.1` and must
never be reachable from the internet.

## 3. Database and Redis

- Forge → Server → Database: create database `socialflow` and a user. Put
  them in `DB_*`.
- Redis: Forge binds it to `127.0.0.1`. If the queue runs on another server,
  set `requirepass` and `REDIS_PASSWORD`, and allow only that server's IP.
- Backups: Forge → Server → Backups (daily Postgres dump to S3 / R2, keep at
  least 7 days). Test a restore once.

## 4. Site

1. Forge → **New Site**: domain `staging.example.com`, project type
   *Laravel*, web directory `/public`, PHP 8.3.
2. Install the repository (branch `main`, or a `staging` branch). Leave
   "Install Composer dependencies" on.
3. **SSL**: Site → SSL → Let's Encrypt. After it works, the app redirects
   HTTP to HTTPS and sends HSTS on its own.
4. **Environment**: Site → Environment. Paste
   `deploy/env.staging.example` and fill in every `<...>` (see
   [step 5](#5-environment)). Then generate the key:

   ```bash
   php artisan key:generate
   ```

5. **Deploy script**: Site → Deployments → paste `deploy/forge-deploy.sh`.
   Enable *Quick Deploy* if you want pushes to deploy.
6. **Nginx websocket proxy**: Site → Files → Edit Nginx Configuration; paste
   `deploy/nginx/reverb.conf` inside the `server { }` block, above
   `location /`.
7. **Compression**: in the same `server { }` block, paste
   `deploy/nginx/compression.conf` (gzip). If the server's Nginx has the
   brotli module, paste `deploy/nginx/brotli.conf` too; check first, since
   Nginx refuses to start with an unknown directive:

   ```bash
   nginx -V 2>&1 | grep -o brotli; ls /etc/nginx/modules-enabled | grep -i brotli
   ```

   Ubuntu packages the module as `libnginx-mod-http-brotli-filter`. Then run
   `sudo nginx -t` and reload Nginx (Forge does both when you save).
8. **FastCGI buffers**: in the same file, find the PHP block Forge
   generates and paste `deploy/nginx/fastcgi-buffers.conf` after
   `include fastcgi_params;`. Put it inside the `location ~ \.php$` block,
   not elsewhere in `server { }`: a fastcgi setting in that block would
   override a server-level one. It looks like this:

   ```nginx
   location ~ \.php$ {
       fastcgi_split_path_info ^(.+\.php)(/.+)$;
       fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
       fastcgi_index index.php;
       include fastcgi_params;

       # deploy/nginx/fastcgi-buffers.conf
       fastcgi_buffer_size 16k;
       fastcgi_buffers 16 16k;
   }
   ```

   Nginx's default header buffer is 4 KB; a response with bigger headers
   (cookies, CSP, preload links) fails with a 502. If the block already
   has `fastcgi_buffer_size` or `fastcgi_buffers`, edit those lines instead
   of adding new ones: `nginx -t` rejects a directive set twice ("directive
   is duplicate"). Forge runs `nginx -t` and reloads when you save.

## 5. Environment

`deploy/env.staging.example` has every variable with comments. The important
groups:

### App and security

| Variable | Staging value | Notes |
| --- | --- | --- |
| `APP_ENV` | `staging` | `production` on production |
| `APP_DEBUG` | `false` | The app logs a critical error and `app:doctor` fails when it is `true` |
| `APP_URL` | `https://staging.example.com` | Must start with `https://` (`app:doctor` checks) |
| `APP_FORCE_HTTPS` | `true` | 301 to HTTPS for GET/HEAD, 403 for other methods; `/up` exempt |
| `TRUSTED_PROXIES` | empty | Set to the proxy IPs (or `*`) only behind Cloudflare or a load balancer |
| `SESSION_SECURE_COOKIE` | `true` | Default in staging/production |
| `CSP_ENABLED` / `CSP_REPORT_ONLY` | `true` / `false` | Use report-only for the first deploy if unsure |
| `HSTS_ENABLED` | `true` | Only sent over HTTPS |
| `APP_NOINDEX` | `true` | `X-Robots-Tag: noindex` + robots meta; default on when `APP_ENV=staging` |
| `STAGING_BASIC_AUTH_USER` / `_PASSWORD` | set | Optional; protects everything except `/up`, `/stripe/webhook`, `/meta/data-deletion` |

### Queues

| Variable | Value | Why |
| --- | --- | --- |
| `QUEUE_CONNECTION` | `redis` | |
| `REDIS_QUEUE_RETRY_AFTER` | `150` | Above the longest job on `redis` (publish, 120 s) |
| `AGENT_MAX_RUN_MINUTES` | `15` | Agent run budget |
| `REDIS_LONG_QUEUE_RETRY_AFTER` | `990` | Above the agent timeout (`15*60+30` = 930 s); defaults to `AGENT_MAX_RUN_MINUTES*60+90` |

### Storage, PDF, mail

| Variable | Value |
| --- | --- |
| `MEDIA_DISK` | `r2` |
| `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_ENDPOINT` | From Cloudflare (step 8) |
| `FFMPEG_BINARY`, `FFPROBE_BINARY` | `/usr/bin/ffmpeg`, `/usr/bin/ffprobe` |
| `REPORTS_PDF_DRIVER` | `gotenberg` |
| `GOTENBERG_URL` | `http://127.0.0.1:3000` |
| `MAIL_MAILER` | `smtp` (Postmark SMTP, step 9) |
| `MAIL_FROM_ADDRESS` | An address on the verified Postmark domain |

### Billing, AI, Meta, Sentry

| Variable | Value |
| --- | --- |
| `BILLING_DRIVER` | `stripe` |
| `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_*` | Stripe test mode (step 10) |
| `AI_DRIVER`, `AI_PROVIDER`, `*_API_KEY` | `sdk`, your provider, its key |
| `SOCIAL_DRIVER` | `fake` until the platform apps pass review |
| `META_APP_SECRET` | Meta app → Settings → Basic → App secret |
| `SENTRY_LARAVEL_DSN`, `SENTRY_ENVIRONMENT` | From Sentry (step 11), `staging` |
| `HORIZON_ADMIN_EMAILS` | Who may open `/horizon` (step 6), comma separated |
| `SUPER_ADMIN_EMAILS` | Who may open the `/admin` panel (step 6), comma separated; 2FA required |
| `ADMIN_IP_ALLOWLIST` | Optional: IPs / CIDRs allowed to open `/admin` (empty = any) |

After changing the environment, deploy again (the deploy script runs
`php artisan optimize`, which caches the config).

## 6. Queue workers (Horizon)

One Horizon daemon runs every queue. Forge → Server → Daemons → New Daemon,
with the settings from `deploy/supervisor/horizon.conf`:

- Command: `php artisan horizon`, directory: the site path, user: `forge`.
- **Stop wait seconds: 960**. This is longer than the longest job (the
  agent, 930 s), so `horizon:terminate` on deploy lets a running agent run
  finish instead of killing it.

Supervisors and queues (`config/horizon.php`):

| Supervisor | Connection | Queues | Timeout | Tries | Max processes (production) |
| --- | --- | --- | --- | --- | --- |
| `supervisor-default` | `redis` | `default` (mail, notifications, small jobs) | 60 s | 1 | 10 |
| `supervisor-publish` | `redis` | `publish-facebook`, `publish-instagram`, `publish-linkedin`, `publish-x`, `publish-youtube`, `publish-pinterest`, `publish-tiktok` | 120 s | 3 | 9 |
| `supervisor-metrics` | `redis` | `metrics-*`, one per platform | 60 s | 0 (rate-limit releases) | 4 |
| `supervisor-media` | `redis-long` | `media` (image/video processing, channel avatars, file deletion) | 320 s | 3 | 3 |
| `supervisor-reports` | `redis-long` | `reports` (PDF reports, report emails, data exports) | 180 s | 3 | 2 |
| `supervisor-agent` | `redis-long` | `agent` | `AGENT_MAX_RUN_MINUTES*60+30` (930 s) | 1 | 3 |

**Why two connections:** a job that runs longer than its connection's
`retry_after` is handed to a second worker while the first is still running.
The `redis` connection (`retry_after` 150 s) carries the short jobs; the
`redis-long` connection (`retry_after` 990 s) carries media, reports and the
agent. `tests/Feature/HorizonConfigTest.php` fails if a timeout ever reaches
its connection's `retry_after`.

### Horizon dashboard access

The dashboard is at `/horizon`. Outside `local` it is closed to everyone
except the emails in **`HORIZON_ADMIN_EMAILS`** (comma separated; spaces and
letter case are ignored), with no code change:

```dotenv
HORIZON_ADMIN_EMAILS=ops@example.com,dev@example.com
```

Each person must be signed in to SocialFlow with that email, and the email
must be verified. Empty or unset means nobody can open it. After changing
the variable, deploy again (or run `php artisan config:cache`) so the cached
config picks it up.

### Super-admin panel access

The internal panel is at `/admin` (docs/PLAN.md, "Super-admin panel"). It
opens only for the emails in **`SUPER_ADMIN_EMAILS`** (comma separated,
case-insensitive) whose account is verified **and has two-factor
authentication confirmed** (Settings → Security). Optionally restrict it
to office / VPN addresses:

```dotenv
SUPER_ADMIN_EMAILS=ops@example.com
ADMIN_IP_ALLOWLIST=203.0.113.0/24,198.51.100.7
```

Everyone else, guests included, gets a plain 404. Behind a load balancer,
`TRUSTED_PROXIES` must be right or every request looks like it comes from
the proxy. Run `php artisan config:cache` after a change. The scheduler
runs `admin:expire-plan-overrides` hourly.

With Redis sessions, suspending a user can't delete their sessions up
front; they are logged out on their next request instead.

## 7. Scheduler

Forge → Server → Scheduler → New Job: `php artisan schedule:run`, every
minute, user `forge` (`deploy/cron`). It runs post dispatch every minute,
metrics, reports, billing expiry, AI credit rollover, agent cleanup,
`exports:prune` (daily) and `channels:refresh-avatars` (weekly). A heartbeat
written every minute lets `app:doctor` check that the scheduler is alive.

## 8. Cloudflare R2

1. R2 → Create bucket `socialflow-staging`. Keep **public access off**: the
   app hands out short-lived signed URLs.
2. R2 → Manage API tokens → *Object Read & Write* on that bucket only. Put
   the key, secret and `https://<account-id>.r2.cloudflarestorage.com` in
   `R2_*`.
3. CORS (bucket → Settings → CORS), so the browser can show and download
   signed media:

   ```json
   [{ "AllowedOrigins": ["https://staging.example.com"], "AllowedMethods": ["GET", "HEAD"], "AllowedHeaders": ["*"], "MaxAgeSeconds": 3600 }]
   ```

The CSP allows images and video from the R2 endpoint only. Channel avatars
are downloaded by a queued job and served from our own domain, so no social
CDN (fbcdn, twimg, ...) is ever in the CSP.

## 9. Mail (Postmark)

1. Postmark → Servers → create a server, **Transactional** stream.
2. Sender Signatures → add your domain and add the DNS records it shows:
   DKIM (TXT) and Return-Path (CNAME). Add an SPF include
   (`include:spf.mtasvcs.com`) to your existing SPF record and a DMARC record
   (`_dmarc` TXT `v=DMARC1; p=none; rua=mailto:...`, raised to `quarantine`
   later).
3. Use the server API token as both `MAIL_USERNAME` and `MAIL_PASSWORD`, with
   `MAIL_HOST=smtp.postmarkapp.com` and `MAIL_PORT=587`.
4. Check: `php artisan app:doctor` shows the mailer, then trigger a password
   reset for your own account.

## 10. Stripe

1. Test mode → Products: create Starter, Pro and Agency, each with a monthly
   and a yearly price. Put the price IDs in `STRIPE_PRICE_*`.
2. Developers → Webhooks → endpoint `https://staging.example.com/stripe/webhook`
   (open even with staging basic auth). Events:
   `customer.subscription.created`, `customer.subscription.updated`,
   `customer.subscription.deleted`, `invoice.paid`, `invoice.payment_failed`,
   `customer.updated` and `payment_method.attached` (the last two clear the
   "add your payment method" banner after an ownership transfer). Put the signing
   secret in `STRIPE_WEBHOOK_SECRET`.
3. Settings → Billing → Customer portal: allow updating payment methods,
   switching plans and cancelling.

## 11. Sentry

1. Create a *Laravel* project; copy the DSN to `SENTRY_LARAVEL_DSN`, set
   `SENTRY_ENVIRONMENT=staging`.
2. Nothing else: `config/sentry.php` already sends **no personal data**.
   `send_default_pii` is off; `App\Support\SentryScrubber` removes request
   bodies, cookies, query strings, emails, tokens, SQL and quoted text (post
   content, prompts) from every event and breadcrumb, and keeps only the user
   ID. Performance tracing is off (`SENTRY_TRACES_SAMPLE_RATE=0`).
3. Check: `php artisan sentry:test` should create one event.

## 12. Reverb, Gotenberg and Meta

### Reverb (live notifications, agent progress)

Forge → Daemons → New Daemon, from `deploy/supervisor/reverb.conf`:
`php artisan reverb:start --host=127.0.0.1 --port=8080`. The browser connects
to `wss://staging.example.com/app/...` through the Nginx snippet from
step 4. The `VITE_REVERB_*` variables are baked into the JS at build time, so
deploy again after changing them. Without Reverb the notification bell falls
back to polling.

### Gotenberg (PDF reports)

```bash
sudo mkdir -p /opt/gotenberg
```

```bash
sudo cp deploy/gotenberg/docker-compose.yml /opt/gotenberg/
```

```bash
cd /opt/gotenberg && sudo docker compose up -d
```

The compose file:

- publishes on **127.0.0.1:3000 only**, so it is private to this server;
- sets `--chromium-disable-javascript=true`: report HTML has no scripts;
- sets `--chromium-allow-list=^(data:|file:///tmp/.*index\.html$)` and
  `--chromium-deny-list=^(file|https?|ftp|wss?):`, so Chromium can load
  only the uploaded page and inlined `data:` assets, never a network URL or
  another local file;
- caps memory at 1 GB and disables LibreOffice routes, webhooks and metrics.

With workers on a separate server, publish on the private network IP and
allow only the worker server in the firewall. Never on `0.0.0.0`.

### Meta (Facebook / Instagram app)

App Dashboard → Settings → Basic:

- Privacy Policy URL: `https://staging.example.com/privacy`
- Terms of Service URL: `https://staging.example.com/terms`
- User data deletion → *Data deletion callback URL*:
  `https://staging.example.com/meta/data-deletion`

When a person removes the app in their Facebook settings, Meta POSTs a
`signed_request`. The app verifies it with `META_APP_SECRET` (HMAC-SHA256;
400 otherwise), deletes the Facebook and Instagram channels that person
connected, and answers with a confirmation code and a status page URL
(`/data-deletion/status/{code}`).

## 13. First deploy and checks

1. Deploy (Forge → Deploy Now). The script ends with
   `php artisan app:doctor --skip=horizon,scheduler`, so a broken server
   fails the deploy.
2. Start the Horizon and Reverb daemons, wait a minute, then run the full
   check:

   ```bash
   php artisan app:doctor
   ```

   It checks PHP extensions, `APP_KEY`, `APP_DEBUG=false`, `APP_URL` on
   HTTPS, the database, Redis, an R2 write/read/delete, ffmpeg/ffprobe,
   Gotenberg `/health`, the mail config, Horizon running, the scheduler
   heartbeat and the Sentry DSN (warning only). Every line must be `PASS`.
   `--json` gives machine-readable output.
3. Health endpoint (for Forge's or an external uptime monitor):

   ```bash
   curl -s https://staging.example.com/up
   ```

   `{"status":"ok","checks":{"database":"ok","redis":"ok"}}` with 200, or 503
   when the database or Redis is down. It never shows versions, hosts or
   error messages.
4. Security headers:

   ```bash
   curl -sI https://staging.example.com/login -u '<staging-user>:<password>'
   ```

   Expect `Strict-Transport-Security`, `Content-Security-Policy`,
   `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`,
   `Referrer-Policy` and, on staging, `X-Robots-Tag: noindex, nofollow`.
5. **Compression on**: HTML, the built CSS and JS, and XML come back
   compressed (`br` with the brotli module, otherwise `gzip`):

   ```bash
   for path in / /build/manifest.json /sitemap.xml; do curl -s -o /dev/null -D - -H 'Accept-Encoding: br, gzip' "https://staging.example.com$path" -u '<staging-user>:<password>' | grep -i -E '^HTTP|^content-encoding'; done
   ```

   Every line pair must be `200` with `content-encoding: br` or `gzip`. For
   a JS and a CSS file, take two `/build/assets/...` paths from the page
   source and run the same command. No `content-encoding` line means
   `compression.conf` is missing from the site's `server { }` block.
6. Smoke test: register, connect a fake channel, schedule a post, upload an
   image and a video, generate a PDF report, request a data export.

## 14. Production differences

- `APP_ENV=production`, `APP_NOINDEX=false`, no `STAGING_BASIC_AUTH_*`.
- Stripe live keys, prices and a live webhook endpoint.
- A separate R2 bucket, Postmark server and Sentry environment.
- Consider `HSTS_INCLUDE_SUBDOMAINS=true` once every subdomain is on HTTPS.
- The legal pages (`/privacy`, `/terms`, `/data-deletion`, `/cookies`) are
  **templates**: replace `[COMPANY NAME]`, `[ADDRESS]` and `[CONTACT EMAIL]`
  in `resources/js/layouts/legal-layout.tsx` and have a lawyer review them
  before launch.

## 15. Troubleshooting

| Symptom | Check |
| --- | --- |
| Jobs run twice | A job's timeout reached its connection's `retry_after`; see step 6 |
| Agent runs killed on deploy | Horizon daemon `stopwaitsecs` below 960 |
| Images missing in the browser | R2 CORS, `R2_ENDPOINT` (the CSP is built from it) |
| Live bell not updating | Reverb daemon, the Nginx snippet, `VITE_REVERB_*` at build time |
| PDF reports fail | `curl http://127.0.0.1:3000/health` on the server; `docker logs` |
| `/horizon` is 403 | Your email is not in `HORIZON_ADMIN_EMAILS`, is not verified, or the config cache is stale |
| Mail not arriving | Postmark activity log, the DKIM/Return-Path DNS records |
| Redirect loop behind Cloudflare | Set `TRUSTED_PROXIES` and use SSL mode *Full (strict)* |
| No `content-encoding` on pages or assets | `deploy/nginx/compression.conf` in the site's `server { }` block, then `sudo nginx -t` and reload |
| Nginx won't start after adding `brotli.conf` | The brotli module isn't installed: remove `brotli.conf` (gzip alone is fine) or install `libnginx-mod-http-brotli-filter` |
| 502 and "upstream sent too big header" in the Nginx error log (`/var/log/nginx/<site>-error.log`) | Response headers are bigger than Nginx's FastCGI header buffer (4 KB by default). Add `deploy/nginx/fastcgi-buffers.conf` (`fastcgi_buffer_size 16k; fastcgi_buffers 16 16k;`) inside the site's `location ~ \.php$` block, see [step 4](#4-site), then `sudo nginx -t` and reload. If it comes back, find what grew the headers: `curl -s -o /dev/null -D - https://<host>/ \| wc -c` should stay under ~3.5 KB (the `Link` preload header is capped at 8 assets in `bootstrap/app.php`) |
