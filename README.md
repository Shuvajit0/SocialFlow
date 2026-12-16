# SocialFlow

Multi-tenant social media automation SaaS (Laravel 13 + Inertia + React). See [docs/PLAN.md](docs/PLAN.md) for the full plan.

## Requirements

- PHP 8.3+ with `pdo_pgsql`, `redis`, `pcntl`
- PostgreSQL 16, Redis
- Node 22

## Setup

```bash
composer install
cp .env.example .env        # pgsql + redis by default
php artisan key:generate
createdb socialflow
php artisan migrate
npm install && npm run build
```

Run locally:

```bash
composer dev                # app server + vite
php artisan horizon         # queue workers (default + publish-* queues)
```

## Tests

Tests use Pest on in-memory SQLite (no Postgres/Redis needed):

```bash
php artisan test
```

## Security audits

- The `security-audit` workflow runs `composer audit --locked` (fails on any advisory) and
  `npm audit --audit-level=high` on every PR, on pushes to `main` and every Monday 03:00 UTC.
- **Add its `audit` job as a required status check** in the branch protection of `main`
  (Settings → Branches); the workflow alone doesn't block a merge.
- Fixing an advisory: update only the affected package to its patched version, without a major bump:
  `composer update vendor/package --with-dependencies`, or the one npm package. Never a full
  `composer update` or `npm audit fix --force`. A fix that needs a major version is a separate change.
- Ignoring: only an advisory **with no fixed version yet**, by its ID, in `composer.json`. JSON has no
  comments, so the reason is the value (why we aren't exposed, when to check again):

    ```json
    "config": {
        "audit": {
            "ignore": {
                "PKSA-xxxx-xxxx-xxxx": "No fix upstream yet; we don't use the affected feature. Recheck 2027-01."
            }
        }
    }
    ```

    Remove the entry as soon as a fix is released.

- Dependabot (`.github/dependabot.yml`): composer and npm get security-update PRs only; GitHub Actions
  also get weekly grouped version updates. Security PRs need "Dependabot security updates" turned on in
  Settings → Code security.

## Multi-tenancy

- Tenant = `Workspace`; membership + role live in `workspace_user` (`App\Enums\WorkspaceRole`).
- Tenant-owned models use `App\Models\Concerns\BelongsToWorkspace`:
    - **Fail-closed** global scope: no current workspace → queries return no rows.
    - `workspace_id` is not fillable and is forced from the current workspace on create.
    - `Model::acrossWorkspaces()` is the explicit opt-out for console commands / scheduler jobs.
    - Models restored by queued jobs (`SerializesModels`) bypass the scope; the job must
      set `App\Support\CurrentWorkspace` before running further scoped queries
      (`app(CurrentWorkspace::class)->runAs($workspace, fn () => ...)`).
- Web routes that need a tenant use the `workspace` middleware (`SetCurrentWorkspace`).

## Team

- Users can belong to many workspaces; the sidebar switcher sets `users.current_workspace_id`
  (`PUT /current-workspace`). `/workspaces/create` makes a new one owned by the user.
- Every role rule lives in `App\Policies\WorkspacePolicy` (`ChecksWorkspaceRole` only delegates to it).
  The billing owner (`workspaces.owner_id`) can't be demoted or removed by anyone; owners can't
  demote or remove themselves.
- `App\Services\Workspaces\WorkspaceMembers` changes memberships under a lock on the workspace row
  (at least one owner, billing owner untouched, plan seats). Ownership transfer is not built yet.
- Invitations (`workspace_invitations`): only a sha256 of the token is stored. The emailed link is a
  signed URL with the plain token, valid for 7 days, and only for the invited email. Guests who
  register with that email join automatically. The link is also shown once to the inviter.
- Seats per plan live in `config/plans.php` (read through `App\Services\Plans\PlanLimits`): members other
  than the billing owner plus pending invitations. Invitation emails are rate limited in `config/team.php`.

## E2E

```bash
cp .env.e2e.example .env.e2e   # no APP_KEY committed; e2e:prepare generates one into .env.e2e
npm run e2e
```

## Media library

- Files go to the disk in `MEDIA_DISK` (`local` in dev/test, `r2` in production; R2 credentials via the `R2_*` env vars).
  Each `media` row stores its own disk.
- Upload limits, per-plan retention days, preview variant sizes, `max_pixels` and ffmpeg settings live in `config/media.php`.
- `ProcessMedia` (queue `media`) builds WebP preview variants with Intervention Image (GD). Videos need `ffmpeg` + `ffprobe`
  on the worker; without them the video is marked `skipped` and a warning is logged. Variants are previews only:
  publishing always uses the original file.
- Expiry rules live in `App\Services\Media\MediaRetention`; `media:cleanup-expired` runs daily (warns 2 days before deleting).
