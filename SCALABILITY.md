# Backend scalability

How the Laravel backend stays fast as clients, staff and data grow. It starts on Hostinger Cloud hosting and scales by moving to a VPS and then more servers, by changing configuration, not code. Read with [ARCHITECTURE.md](ARCHITECTURE.md) and [DATABASE.md](DATABASE.md).

## Growth targets

The design must handle these without changes to the code, only to infrastructure:

| | Launch | Year 1 | Design limit |
|---|---|---|---|
| Client companies | 5 | 200 | 5,000 |
| Employees | 200 | 10,000 | 250,000 |
| Shifts per year | 10,000 | 500,000 | 15 million |
| Clock-ins per day (v2) | 200 | 10,000 | 250,000 |
| Peak requests per second | 5 | 100 | 2,000 |

Peaks come at predictable times: shift changeovers (clock-ins), Sunday evening (rosters published), Monday morning (managers checking the week).

## Response time targets

| Operation | p95 |
|---|---|
| Page load (Inertia response) | < 300ms |
| Save, move or delete a shift, with issue check | < 150ms |
| Publish a roster (request returns; notifications sent by queue) | < 500ms |
| Auto-fill, 50 people × 7 days | < 2s (queued above 100 people) |
| Clock-in API | < 200ms |
| Report for one branch, one month | < 1s; larger ranges run as a queued export |

## Principles

1. **Code never depends on the driver.** Cache, queue, session, broadcast and file storage go through Laravel's interfaces. Hostinger Cloud uses the database and local-disk drivers; a VPS uses Redis, Reverb and S3. Moving up a stage changes `.env`, not code.
2. **Shared state lives outside PHP processes.** Sessions, cache, locks and queued jobs are in MySQL now (Redis later), and uploads go through `Storage`. Any server can handle any request, so a later setup can add servers behind a load balancer.
3. **Slow work goes to queues.** Notifications, exports, imports, auto-fill on large rosters, report building and webhooks never run inside a web request.
4. **Queries are bounded.** Every list is paginated or limited to a date range (normally one roster week). No unbounded `->get()` on company data.
5. **One query per list, not one per row.** Eager-load relations; `Model::preventLazyLoading()` is on outside production and fails tests.
6. **Calculate once, cache with care.** Coverage and issues for a roster week are cached under the roster's version, so a change makes the old entry unused.
7. **Tenant-aware everything.** Every index starts with `company_id` or a column that belongs to a single company, so one large client doesn't slow the others.
8. **Light on shared hosting.** Requests stay short, polling responses are tiny, and jobs finish in under 30 seconds (split bigger work into batches), so the plan's CPU, memory and process limits last as long as possible.

## Scaling stages

| Stage | Hosting | Setup | Move on when |
|---|---|---|---|
| 1 (now) | Hostinger Cloud hosting | PHP 8.4, MySQL for data, cache, sessions and queue; cron every minute runs the scheduler, which runs the queue worker; live updates by polling; files on the server's private disk; Hostinger's daily backups plus our own off-site database backup | Any of: queued notifications regularly wait over 2 minutes; the plan's CPU, memory or process limits are hit at peak; clients need instant live updates; around 20 companies or 1,000 employees |
| 2 | One VPS (e.g. Hostinger KVM 2 or larger), optionally managed with Laravel Forge | Nginx, PHP-FPM, MySQL, Redis, Horizon and Reverb kept running by Supervisor. `.env`: `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `BROADCAST_CONNECTION=reverb` | CPU over 60% at peak, or ~200 companies |
| 3 | Several servers | 2+ app servers behind a load balancer; separate worker server for Horizon; managed MySQL; S3-compatible file storage; CDN for built assets; Laravel Octane (FrankenPHP) on app servers | ~1,000 companies |
| 4 | Design limit | MySQL read replica for reports and exports; partition the largest tables by month; separate Redis for cache and queues; several Reverb servers using Redis pub/sub; a very large client on its own database if needed | |

Move up a stage because monitoring shows a need, not in advance. Moving from stage 1 to 2: copy the database with `mysqldump`, copy `storage/app`, change `.env`, point DNS at the VPS.

## Database

- **Engine:** MariaDB 12.3, as on Hostinger, with Laravel's `mariadb` driver; CI uses the same version. InnoDB, `utf8mb4`, connection time zone UTC. Hostinger allows 75 connections per database user; short requests keep well under it.
- **Indexes** (see [DATABASE.md](DATABASE.md)): `shifts (company_id, branch_id, roster_date)`, `shifts (employee_id, starts_at)` for rest and overlap checks, `leave_requests (company_id, status)`, `attendance_records (company_id, branch_id, clock_in_at)`. Check every new query with `EXPLAIN` on seeded production-sized data.
- **Overlap checks:** MySQL can't enforce "no overlapping shifts" in the schema, so `app/Rostering` checks it inside a transaction that first locks the employee's row (`lockForUpdate`). Two managers saving at once are handled one after the other.
- **Read replica** (stage 4): Laravel's `read`/`write` connection config, with `sticky => true` so a user reads their own writes. Reports and exports read from the replica.
- **Partitioning** (stage 4): `attendance_records` and `activity_log` by month. MySQL partitioned tables can't have foreign keys, so these tables keep indexes and rely on the application for integrity.
- **Retention:** clock-in locations deleted after 90 days; activity log kept 2 years, then archived to storage; finished jobs and old cache rows pruned daily so the database driver tables stay small.
- **Connections:** Hostinger limits concurrent connections and processes per account; short requests and no long-polling keep within them.
- **Migrations** must be safe on large tables: add indexes with online DDL (`ALGORITHM=INPLACE, LOCK=NONE`), add nullable columns first and backfill in a queued job, never rename a column in one release.

## Caching

| What | Key | Cleared when |
|---|---|---|
| Company settings, trading hours, templates | `company:{id}:settings:v{n}` | Settings saved (the version increments) |
| Coverage and issues for a roster week | `roster:{id}:analysis:v{version}` | Any shift in that week changes (the version increments) |
| Dashboard figures | `branch:{id}:dashboard:{date}` | 60 seconds, or a shift change today |
| Permissions | spatie/laravel-permission's own cache | Role or permission change |

Use versioned keys, never cache tags (the database cache store doesn't support them) and never "clear all". Cache must never be the only copy of anything.

## Queues

Four queues, so slow work never delays urgent work. The names are the same at every stage.

| Queue | Jobs |
|---|---|
| `critical` | Clock-in processing, missed-shift alerts |
| `notifications` | Push, email, WhatsApp |
| `default` | Roster publish fan-out, cache warming |
| `heavy` | Auto-fill for large rosters, imports, exports, reports |

The names are the `App\Enums\Queue` enum: dispatch with `->onQueue(Queue::Notifications->value)`, never a string.

**Stage 1 (Hostinger):** the scheduler runs one worker every minute: `queue:work --queue=critical,notifications,default,heavy --stop-when-empty --max-time=50`, with `withoutOverlapping()`. It takes jobs in that priority order. A notification therefore waits at most about a minute. Set the queue's `retry_after` above the longest job.
**Stage 2+:** Horizon runs the same queues continuously, with autoscaling per queue.

Rules for jobs:
- Idempotent: running a job twice gives the same result (use unique keys, e.g. one "roster published" notification per employee per roster version).
- Small: publishing a roster dispatches one job per employee, in batches (`Bus::batch`), not one job that loops over everyone. Each job finishes in under 30 seconds.
- Retries with backoff (`[10, 60, 300]` seconds); failed jobs alert in Sentry.
- External services (Twilio, push, payroll APIs) are rate-limited with `RateLimited` job middleware.

## Live updates

- **Stage 1:** the roster page polls every 20 seconds while visible, asking only for the roster's `version`. When it changes, the page reloads the week's shifts and issues. A poll is one indexed read, so 50 managers polling cost about 2.5 requests per second.
- **Stage 2+:** Reverb broadcasts a small `RosterUpdated` event ("week 2026-12-21 changed, shifts 412 and 413") and the page stops polling. Broadcasting is queued, so a slow WebSocket server can't slow down saving. Never broadcast full rosters.
- Scale out later by running several Reverb servers with Redis pub/sub scaling enabled.

## Scheduled tasks

One cron job runs `php artisan schedule:run` every minute. Scheduled tasks use `withoutOverlapping()` (and `onOneServer()` from stage 3). Tasks that touch many companies (shift reminders, missed clock-in checks, retention clean-up) dispatch one job per company or per branch, so the work is spread out and each piece stays short.

## Rate limiting and protection

- Login: 5 attempts per minute per email and IP. Invite links: single use, expire after 7 days.
- API: 60 requests per minute per user; clock-in 10 per minute; roster polling 6 per minute per user.
- Imports: maximum 5,000 rows and 5 MB per file.
- A company over its plan's limits gets a clear message, not an error page.

## Observability

- **Sentry:** errors and performance traces for PHP and JavaScript.
- **Laravel Pulse:** slow requests, slow queries, slow jobs, queue sizes, busiest users (stored in MySQL; sampled to keep its load low).
- **Queue wait:** `queue:check-wait` runs every 5 minutes and reports to Sentry when the oldest waiting job is older than 2 minutes (`critical`: 1 minute). *(Stage 2+)* Horizon shows the same, and the command skips non-database queues.
- **Database:** MySQL slow query log where the host allows it, otherwise Pulse's slow queries; review monthly; anything over 500ms gets fixed.
- **Hosting limits:** check CPU, memory and process usage in hPanel weekly; repeated limit hits mean it's time for stage 2.
- **Uptime:** external check on `/up` every minute.
- Logs: daily files with `company_id`, `user_id` and request ID; errors also go to Sentry.

## Load testing

Before version 1 and before each stage change:
- Seed a production-sized data set (`php artisan db:seed --class=LoadTestSeeder`: 200 companies, 10,000 employees, 1 year of shifts).
- Run k6 scripts in `tests/load/` for: opening the roster week, saving shifts, publishing a roster with 100 employees, and 1,000 clock-ins within 5 minutes.
- Don't load-test against Hostinger shared or cloud hosting; their terms may treat it as abuse. Test a copy on a VPS of similar size, or locally, and measure Hostinger with real traffic and hPanel's usage graphs.
- Pass when the response time targets above are met at 2× the expected peak.
