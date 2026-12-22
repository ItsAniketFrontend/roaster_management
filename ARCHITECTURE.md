# Architecture

## Overview

One Laravel application serves three things:

1. **Admin web app** for company admins and branch managers: Inertia.js pages rendered with React.
2. **Employee PWA** under `/app`: the same stack, designed for phones, installable, with web push.
3. **JSON API** under `/api/v1`: used by the PWA for a few actions (clock-in, push subscriptions) and, later, by native apps and integrations.

Frontend design and performance budgets are in [FRONTEND.md](FRONTEND.md). How the backend scales is in [SCALABILITY.md](SCALABILITY.md). How it's hosted is in [DEPLOYMENT.md](DEPLOYMENT.md).

**Hosting now:** Hostinger Cloud hosting: PHP, MySQL, cron and SSH, but no Redis, no PostgreSQL and no long-running processes. Everything below works within that. Parts marked *(VPS)* are switched on by configuration when we move to a VPS ([SCALABILITY.md](SCALABILITY.md), stage 2); the code doesn't change.

```
 Browser (admin)      Phone (PWA)          Integrations (later)
       │                   │                      │
       └──── Inertia ──────┼──── /api/v1 (Sanctum tokens)
                           │
                    Laravel application
        ┌──────────────┬───┴──────────┬─────────────────┐
   Controllers     Rostering engine   Notifications     Queued jobs
        │               │                  │                 │
      MySQL ◄───────────┴──────────────────┼─────────────────┘
   (data, cache, sessions, job queue)  Mail / Web push /
                                       WhatsApp (Twilio)
   Cron every minute ─► scheduler ─► queue worker, reminders
   Browser polls every 20s ─► live roster updates   (VPS: Reverb WebSockets)
```

## Stack

| Concern | Choice | Notes |
|---|---|---|
| Language | PHP 8.4, TypeScript 5 | Strict types in both |
| Framework | Laravel 13 | Built on the official React starter kit (Fortify authentication, Wayfinder typed routes) |
| Pages | Inertia.js 3 + React 19 | Server routes and controllers, React views, no separate SPA router |
| Styling | Tailwind CSS 4 | Design tokens from the prototype (Outfit font, cobalt theme) |
| Drag and drop | dnd-kit | Roster grid |
| Data fetching inside pages | Inertia partial reloads; Inertia `usePoll` for live updates | |
| Database | MariaDB 12.3 (what Hostinger runs), Laravel's `mariadb` driver | UTC `datetime` for shift times; `utf8mb4` |
| Cache, queues, sessions | Database driver | *(VPS)* Redis 7 and Horizon |
| Live updates | Polling every 20 seconds while the page is visible | *(VPS)* Laravel Reverb + Echo |
| File storage | Local private disk on the server | *(later)* S3-compatible storage, same `Storage` calls |
| Auth | Laravel's starter kit auth (session) for web; Sanctum tokens for `/api/v1` | |
| Roles and permissions | spatie/laravel-permission (teams mode, team = company) | Roles are shared; each assignment belongs to one company. Platform admin is a user flag |
| Audit log | spatie/laravel-activitylog | Version 2 |
| Excel / PDF | maatwebsite/excel, barryvdh/laravel-dompdf | |
| Web push | laravel-notification-channels/webpush | VAPID keys |
| WhatsApp / SMS | Twilio (or Gupshup for India) via a notification channel | |
| PWA | vite-plugin-pwa | Manifest, service worker, offline cache |
| Tests | Pest 5, Laravel's test helpers; Vitest + Testing Library for React | |
| Code style and static checks | Laravel Pint, Larastan (PHPStan), Vite+ (Oxlint, Oxfmt), TypeScript | Run in CI |
| Errors and monitoring | Sentry, Laravel Pulse | |

## Application structure

```
app/
  Enums/                 ShiftKind, LeaveType, RequestStatus, RosterStatus, Role ...
  Models/                Company, Branch, Employee, Roster, Shift, LeaveRequest ...
  Models/Concerns/       BelongsToCompany (adds company scope and fills company_id)
  Policies/              One per model; every controller action is authorised
  Http/Controllers/
    Admin/               Roster, Shift, Employee, Request, Report, Settings controllers
    App/                 Employee PWA controllers
    Api/V1/              JSON endpoints
  Http/Requests/         Form requests with validation
  Http/Resources/        API resources (JSON shape for Inertia props and the API)
  Actions/               Single-purpose classes: PublishRoster, ApproveLeave, CopyWeek ...
  Rostering/             The rules engine (plain PHP, no HTTP):
    ShiftValidator.php     returns a list of Issue objects for a shift or a week
    CoverageCalculator.php staff on the floor per 30-minute slot, short-staffed periods
    AutoFiller.php         fills short periods from templates
    HoursCalculator.php    paid hours, wages
    Issue.php              code, severity, message, shift id
  Notifications/         RosterPublished, ShiftChanged, LeaveDecided, ShiftReminder ...
  Jobs/                  SendShiftReminders, RunAutoFill (for large rosters), ExportRoster
  Events/                RosterUpdated (broadcast on the branch channel)
resources/js/
  pages/admin/           Dashboard, Roster/Week, Roster/Day, People, Requests, Reports, Settings
  pages/app/             MyShifts, RequestLeave, AskCover, ClockIn, Availability
  components/roster/     Grid, ShiftChip, Timeline, CoverageRow, IssueList, ShiftDialog
  components/ui/         shadcn/ui parts: buttons, dialogs, inputs, toasts
  lib/                   time formatting, API helpers
  types/                 TypeScript types generated from API resources
```

Business rules live in `app/Rostering` and nowhere else. Controllers, jobs and the API call into it, so a rule behaves the same everywhere. The React grid shows the issues the server returns; it may check locally for instant feedback, but the server's answer wins.

## Multi-tenancy

- **One database, shared tables**, each with a `company_id` column.
- The `BelongsToCompany` trait (`app/Models/Concerns`) adds a global scope (`where company_id = current company`) and sets `company_id` on create. It refuses to create a row for another company or move a row between companies (`CompanyMismatch`).
- **Fail closed:** with no current company, scoped queries return nothing. Seeders, console commands and tests set one with `CurrentCompany::set()` or `CurrentCompany::run($company, fn () => ...)`; reaching across companies needs an explicit `withoutGlobalScope(CompanyScope::class)`, which only platform-admin code may use.
- The current company comes from the signed-in user: the `SetCurrentCompany` middleware runs before route model binding, so a `{branch}` from another company is a 404. Platform admins switch company explicitly, and the switch is logged.
- `App\Support\CurrentCompany` keeps the company in Laravel's `Context`, so every log line carries `company_id` and a queued job runs for the company it was dispatched for. Setting it also sets spatie/laravel-permission's team id, so role checks use the same company.
- Policies check branch access as well: a branch manager sees only their branches (`branch_user`), the Super admin (`company_admin`) everything in their company, and employees nothing in the admin app. Role checks run in the current company, so a role held in one company never counts in another. Helpers on `User`: `role()`, `isCompanyAdminOf()`, `managesBranch()`.
- Platform admins pass every policy (`Gate::before` in `AppServiceProvider`), but the company scope still shows them nothing until they switch into a company.
- Pages receive `auth.role` (value and label) to show only the menus a user may use; the server's policies still decide every request.
- Tests must prove that company A cannot read or change company B's records (see [CONTRIBUTING.md](CONTRIBUTING.md)).

A database per client (stancl/tenancy) is not needed now. Revisit if a client contractually requires separate data storage.

## Time handling

- Every branch has an IANA time zone, e.g. `Australia/Perth` for Wanneroo.
- Shifts store `starts_at` and `ends_at` as `datetime` in UTC (MySQL has no time-zone-aware type; `timestamp` is avoided because it ends in 2038 and converts with the session time zone). The app and database connection both run in UTC. An overnight shift simply ends on the next day.
- A shift also stores `roster_date`: the local date it belongs to on the roster. A 10pm–6am shift belongs to the day it starts.
- Trading hours and templates store local wall-clock times (`time` columns) and are converted with the branch time zone.
- The UI always shows branch-local times. Never use the browser's time zone for roster logic.

## Real-time updates

- Every roster has a `version` number that increases on every change.
- A manager's open roster page polls every 20 seconds (only while the tab is visible) with a partial reload that asks for the version alone, a tiny response. If the version changed, it reloads the week's shifts and issues.
- The server also dispatches a `RosterUpdated` event. On Hostinger it goes nowhere (`BROADCAST_CONNECTION=null`); *(VPS)* with Reverb it is broadcast on `private-branch.{id}.roster` and the page stops polling. Both paths call the same reload function, so the switch is configuration only.
- Simultaneous edits: last write wins for each shift. Each shift has an `updated_at`; if the client's copy is stale, the server returns 409 and the UI refreshes. A roster-level lock is not needed.

## Notifications

| Event | Who | Channels |
|---|---|---|
| Roster published or re-published | Every employee with a shift that week | Push, email; WhatsApp if enabled |
| Your shift changed after publishing | That employee | Push, WhatsApp |
| Leave or cover request decided | The requester (and the colleague, for cover) | Push, email |
| New request waiting | Managers of that branch | Push, email digest |
| Shift reminder | The employee, a set time before the shift (default 2 hours) | Push |

Notifications are queued. Each user chooses channels in their profile; the company can turn channels off.

## PWA

- Lives under `/app`, with its own layout and bottom navigation.
- `vite-plugin-pwa` generates the manifest and a service worker. The service worker caches the app shell and the user's last-loaded shifts, so they can be viewed offline.
- Clock-in taps are stored offline and sent when the connection returns, with the original time and a flag that they were sent late.
- Web push works on Android, and on iPhone (iOS 16.4+) once the app has been added to the home screen. The app shows install instructions on iPhone.
- What a PWA cannot do: clock in automatically on arrival, or track location in the background. This is accepted for version 1 (see [DECISIONS.md](DECISIONS.md)).

## Security

- HTTPS only; secure, HTTP-only, same-site session cookies.
- Every route behind auth, every action authorised by a policy.
- Rate limits on login, invite links, clock-in and the API.
- Uploaded photos (clock-in selfies, logos) go to private storage and are served through signed URLs.
- Personal data: staff phone, email and location at clock-in. Keep clock-in locations for a set period (default 90 days), then delete them.
- Back up the database daily, keep 30 days, and test a restore every quarter.

## Environments and deployment

| Environment | Purpose | Deploys |
|---|---|---|
| Local | Development | `composer run dev` |
| Staging | Client demos and testing | Automatically from `main` |
| Production | Live clients | From a version tag after staging sign-off |

- CI (GitHub Actions, `.github/workflows/tests.yml`) on every pull request and push to `main`: `composer run ci:check` (Vite+ lint and format, TypeScript, Pint, PHPStan, Pest), with a MySQL service for the setup step.
- Hosting: Hostinger Cloud hosting. Assets are built in GitHub Actions and copied over SSH; Hostinger never needs Node. Steps in [DEPLOYMENT.md](DEPLOYMENT.md).
- Processes in production: PHP as the web server runs it, plus one cron job every minute that runs the Laravel scheduler. The scheduler starts the queue worker for up to 50 seconds at a time and runs reminders and clean-up. *(VPS)* Supervisor keeps Horizon and Reverb running instead.
- Migrations must stay compatible with the previous release, so a deploy never breaks the running site.
