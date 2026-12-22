# Project notes for AI coding assistants

ShiftGrid is roster (shift scheduling) software: Laravel backend, Inertia + React + TypeScript admin app, and an employee PWA under `/app`. The frontend must feel instant and look polished; the backend must scale by adding servers. Read [README.md](README.md) first; details are in the linked documents.

## Where things are
- Product scope: [PRD.md](PRD.md). Rules the system enforces: [BUSINESS_RULES.md](BUSINESS_RULES.md). Schema: [DATABASE.md](DATABASE.md). Routes: [API.md](API.md). System design: [ARCHITECTURE.md](ARCHITECTURE.md).
- Look, components and speed budgets: [FRONTEND.md](FRONTEND.md). Queries, caching, queues and scaling: [SCALABILITY.md](SCALABILITY.md).
- Plan: [ROADMAP.md](ROADMAP.md). Past decisions: [DECISIONS.md](DECISIONS.md). Workflow: [CONTRIBUTING.md](CONTRIBUTING.md).
- `prototype/` (`index.html`, `style.css`, `script.js`): the approved HTML prototype. Use it as the reference for screens, wording, colours and rule behaviour. Don't copy its code structure into the Laravel app.

## Slash commands
- `/next-task [item]`: build the next ROADMAP item end to end.
- `/check`: run every check and test, fix failures.
- `/perf-check [page]`: check a page or feature against the performance targets.
- `/new-rule [rule]`: add a roster rule with tests and docs.

## Commands
```bash
composer run dev          # Laravel server, queue, logs and Vite together
composer run ci:check     # everything CI runs: frontend lint/format, TypeScript, Pint, PHPStan, Pest
composer test             # PHP only: Pint check, PHPStan, Pest
php artisan test --filter=Name   # one test
composer lint             # fix PHP formatting (Pint)
npm run check:fix         # fix frontend lint and formatting (Vite+: Oxlint and Oxfmt)
npm run types:check       # TypeScript
npm run build             # build the frontend
npm run size              # build, then check every page's first-load JS and CSS against the budgets
bash deploy/deploy.sh     # deploy HEAD to roaster.akshva.in over SSH (DEPLOYMENT.md); only when asked
php artisan migrate:fresh --seed   # reset local data to the prototype's roster
```

On this Windows machine PHP, Composer and the Laravel installer come from Laravel Herd (`%USERPROFILE%\.config\herd\bin`); add it to `PATH` if `php` isn't found. Tests use in-memory SQLite (`phpunit.xml`); local development, CI and production use MariaDB 12.3 (Hostinger's engine).

## Stack as installed
Laravel 13, PHP 8.4, Inertia 3, React 19, TypeScript, Tailwind 4, shadcn/ui components in `resources/js/components/ui`, Fortify for authentication, Wayfinder for typed routes (`resources/js/routes`, `resources/js/actions`, generated, not committed), Vite+ for build, lint and format, Pest 5, Larastan (PHPStan).

## Rules for changes
- Business rules live only in `app/Rostering`. Controllers, jobs and React call it; they never re-implement a rule.
- Every company-owned model uses the `BelongsToCompany` trait. Never query company data without the scope or an explicit `company_id` filter.
- Every route has a policy check. Every new route gets a test where a user from another company is refused.
- Times: store UTC `datetime` (never `timestamp`); display and accept branch-local times. Never use the server's or browser's time zone for roster logic.
- Use enums from `app/Enums`, not string literals, for statuses and kinds.
- New migrations only; never edit merged ones. Keep them safe for zero-downtime deploys.
- When behaviour changes, update the matching document in the same pull request.
- Commit messages follow Conventional Commits. Work on a branch; don't push or open pull requests unless asked.

## Frontend rules (details in FRONTEND.md)
- Use the design tokens and shadcn/ui components; no hard-coded colours, no new UI or state libraries without a DECISIONS.md entry.
- Every page is code-split; heavy libraries load only on the page that needs them.
- Inertia props come from API Resources with only the fields the page uses; refresh with partial reloads.
- Shift edits, moves and request decisions are optimistic, rolled back with a toast on failure.
- Memoise roster rows; virtualise lists over 40 rows; animate only `transform` and `opacity`.
- Every screen has loading (skeleton), empty, error and, in the PWA, offline states. Check at 360px and in dark mode.

## Backend rules (details in SCALABILITY.md)
- No N+1 queries: eager-load; lazy loading is prevented outside production.
- No unbounded queries on company data: paginate or limit to a date range.
- Indexes for every foreign key and filter column; check new queries with `EXPLAIN`.
- Notifications, exports, imports, large auto-fills and reports run in queued, idempotent jobs.
- Production is **Hostinger Cloud hosting** ([DEPLOYMENT.md](DEPLOYMENT.md)): MySQL, database queue run by cron every minute, no Redis, no long-running processes, live updates by polling. Use Laravel's Cache, Queue, Broadcast and Storage interfaces only, so the move to a VPS is a `.env` change.
- Jobs finish in under 30 seconds; split bigger work into batches. Use versioned cache keys, not cache tags (the database store has none).
- Cache roster analysis by roster version; never "clear all".

## Domain words
- **Shift:** timed work with start, end, unpaid break, note. **Duty:** all-day labelled assignment with no hours (e.g. "Training").
- **Branch:** one restaurant or site; every shift belongs to one. First client **Delhi 6** has two: **SR** and **Wanneroo**. A person can work at several branches; rules count all their branches, coverage counts only the branch's own shifts.
- **Short-staffed period:** consecutive 30-minute slots of trading hours with fewer than `min_staff` people on the floor.
- **Issue:** a broken rule on a shift, with a code like `SHORT_REST` and severity `block` or `warn`.
- **Company admin** is shown in the UI as "Super admin". **Platform admin** is our own team.
