# SocialFlow – Laravel social media automation SaaS

Full plan: docs/PLAN.md (ei file age porbe)

## Stack

- Laravel 13, PHP 8.3, Inertia + React + Tailwind
- PostgreSQL (prod), SQLite (test), Redis + Horizon
- laravel/ai SDK for AI features

## Rules

- Sob query workspace-scoped (workspace_id global scope)
- Social platform API kokhono controller theke call hobe na, shudhu queue job theke
- Prottek platform = ekta Provider class (app/Services/Social, `SocialProvider` interface implement kore; `SOCIAL_DRIVER=fake` hole FakeProvider)
- Notun feature-e Pest test likhte hobe; `php artisan test` pass na korle kaj shesh na
- Token column-e `encrypted` cast
