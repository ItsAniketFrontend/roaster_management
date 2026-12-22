# Backend scalability

How the Laravel backend stays fast as clients, staff and data grow. It starts on a small setup and scales by adding servers, without rewriting. Read with [ARCHITECTURE.md](ARCHITECTURE.md) and [DATABASE.md](DATABASE.md).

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

1. **Stateless web servers.** Sessions, cache, queues and locks live in Redis; files in S3-compatible storage. Any server can handle any request, so scaling is adding servers behind the load balancer.
2. **Slow work goes to queues.** Notifications, exports, imports, auto-fill on large rosters, report building, and webhooks never run inside a web request.
3. **Queries are bounded.** Every list is paginated or limited to a date range (normally one roster week). No unbounded `->get()` on company data.
4. **One query per list, not one per row.** Eager-load relations; `Model::preventLazyLoading()` is on outside production and fails tests.
5. **Calculate once, cache with care.** Coverage and issues for a roster week are cached and cleared when a shift in that week changes.
6. **Tenant-aware everything.** Every index starts with `company_id` or a column that belongs to a single company, so one large client doesn't slow the others.

## Scaling stages

| Stage | When | Setup |
|---|---|---|
| 1 | Launch | One app server (PHP-FPM, Horizon, scheduler, Reverb), managed PostgreSQL and managed Redis, S3 storage. Daily backups. |
| 2 | ~50 companies or CPU > 60% at peak | 2+ app servers behind a load balancer; a separate worker server for Horizon; Reverb on its own server; CDN for built assets. |
| 3 | ~500 companies | Laravel Octane (FrankenPHP) on app servers; PostgreSQL read replica for reports and exports; Horizon autoscaling; PgBouncer for database connections. |
| 4 | Design limit | Partition large tables by month; separate Redis instances for cache and queues; several Reverb servers using Redis pub/sub; move a very large client to its own database if needed. |

Move up a stage because monitoring shows a need, not in advance.

## Database

- **Indexes** (see [DATABASE.md](DATABASE.md)): `shifts (company_id, branch_id, roster_date)`, `shifts (employee_id, starts_at)` for rest and overlap checks, `leave_requests (company_id, status)`, `attendance_records (company_id, branch_id, clock_in_at)`. Check every new query with `EXPLAIN ANALYZE` on seeded production-sized data.
- **Overlap checks** use a range query on the indexed `(employee_id, starts_at)`. Later, a PostgreSQL exclusion constraint on `tstzrange(starts_at, ends_at)` per employee can enforce "no overlap" in the database itself.
- **Read replica** (stage 3): Laravel's `read`/`write` connection config, with `sticky => true` so a user reads their own writes. Reports and exports read from the replica.
- **Partitioning** (stage 4): `attendance_records` and `activity_log` by month. `shifts` by year if it passes ~50 million rows.
- **Retention:** clock-in locations deleted after 90 days; activity log kept 2 years, then archived to storage.
- **Connections:** PgBouncer in transaction mode once there are several app servers or Octane workers.
- **Migrations** must be safe on large tables: add indexes with `CREATE INDEX CONCURRENTLY`, add nullable columns first and backfill in a queued job, never rename a column in one release.

## Caching

| What | Key | Cleared when |
|---|---|---|
| Company settings, trading hours, templates | `company:{id}:settings` | Settings saved |
| Coverage and issues for a roster week | `roster:{id}:analysis:v{version}` | Any shift in that week changes (the version increments) |
| Dashboard figures | `branch:{id}:dashboard:{date}` | 60 seconds, or a shift change today |
| Permissions | spatie/laravel-permission's own cache | Role or permission change |

Use cache tags or versioned keys, never "clear all". Cache must never be the only copy of anything.

## Queues

Horizon with separate queues so slow work never delays urgent work:

| Queue | Jobs | Workers (stage 1 → 3) |
|---|---|---|
| `critical` | Clock-in processing, missed-shift alerts | 2 → autoscale |
| `notifications` | Push, email, WhatsApp | 2 → autoscale |
| `default` | Roster publish fan-out, cache warming | 1 → autoscale |
| `heavy` | Auto-fill for large rosters, imports, exports, reports | 1 → 4 |

Rules for jobs:
- Idempotent: running a job twice gives the same result (use unique keys, e.g. one "roster published" notification per employee per roster version).
- Small: publishing a roster dispatches one job per employee, in batches (`Bus::batch`), not one job that loops over everyone.
- Retries with backoff (`[10, 60, 300]` seconds); failed jobs alert in Sentry.
- External services (Twilio, push, payroll APIs) are rate-limited with `RateLimited` job middleware.

## Real-time (Reverb)

- Broadcast only small events ("week 2026-12-21 changed, shifts 412 and 413"); clients fetch the data themselves through a partial reload. Never broadcast full rosters.
- Broadcasting is queued, so a slow WebSocket server can't slow down saving.
- Scale out by running several Reverb servers with Redis pub/sub scaling enabled.

## Scheduled tasks

The scheduler runs on one server only (`->onOneServer()`). Tasks that touch many companies (shift reminders, missed clock-in checks, retention clean-up) dispatch one job per company or per branch, so they spread across workers.

## Rate limiting and protection

- Login: 5 attempts per minute per email and IP. Invite links: single use, expire after 7 days.
- API: 60 requests per minute per user; clock-in 10 per minute.
- Imports: maximum 5,000 rows and 5 MB per file.
- A company over its plan's limits gets a clear message, not an error page.

## Observability

- **Sentry:** errors and performance traces for PHP and JavaScript.
- **Laravel Pulse:** slow requests, slow queries, slow jobs, queue sizes, busiest users.
- **Horizon:** queue wait times; alert when `critical` waits more than 30 seconds or `notifications` more than 2 minutes.
- **Database:** `pg_stat_statements` reviewed monthly; alert on queries slower than 500ms.
- **Uptime:** external check on `/up` every minute.
- Logs are JSON with `company_id`, `user_id` and request ID, shipped to a central log service.

## Load testing

Before version 1 and before each stage change:
- Seed a production-sized data set (`php artisan db:seed --class=LoadTestSeeder`: 200 companies, 10,000 employees, 1 year of shifts).
- Run k6 scripts in `tests/load/` for: opening the roster week, saving shifts, publishing a roster with 100 employees, and 1,000 clock-ins within 5 minutes.
- Pass when the response time targets above are met at 2× the expected peak.
