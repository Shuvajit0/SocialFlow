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
