# Architecture

## Overview

One Laravel application serves three things:

1. **Admin web app** for company admins and branch managers: Inertia.js pages rendered with React.
2. **Employee PWA** under `/app`: the same stack, designed for phones, installable, with web push.
3. **JSON API** under `/api/v1`: used by the PWA for a few actions (clock-in, push subscriptions) and, later, by native apps and integrations.

Frontend design and performance budgets are in [FRONTEND.md](FRONTEND.md). How the backend scales (queues, caching, replicas, Octane, load tests) is in [SCALABILITY.md](SCALABILITY.md).

```
 Browser (admin)      Phone (PWA)          Integrations (later)
       │                   │                      │
       └──── Inertia ──────┼──── /api/v1 (Sanctum tokens)
                           │
                    Laravel application
        ┌──────────────┬───┴──────────┬─────────────────┐
   Controllers     Rostering engine   Notifications     Jobs (Horizon)
        │               │                  │                 │
   PostgreSQL ◄─────────┘             Mail / Web push /    Redis
                                      WhatsApp (Twilio)
                         Reverb (WebSockets) ─► live roster updates
```

## Stack

| Concern | Choice | Notes |
|---|---|---|
| Language | PHP 8.3+, TypeScript 5 | Strict types in both |
| Framework | Laravel 13 | Built on the official React starter kit (Fortify authentication, Wayfinder typed routes) |
| Pages | Inertia.js 3 + React 19 | Server routes and controllers, React views, no separate SPA router |
| Styling | Tailwind CSS 4 | Design tokens from the prototype (Outfit font, cobalt theme) |
| Drag and drop | dnd-kit | Roster grid |
| Data fetching inside pages | Inertia partial reloads; TanStack Query only where a page polls or caches | |
| Database | PostgreSQL 16 | `timestamptz` for shift times |
| Cache, queues, sessions | Redis 7 | Horizon dashboard for queues |
| WebSockets | Laravel Reverb + Laravel Echo | Live roster edits between managers |
| Auth | Laravel's starter kit auth (session) for web; Sanctum tokens for `/api/v1` | |
| Roles and permissions | spatie/laravel-permission | Roles are scoped to a company |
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
- The `BelongsToCompany` trait adds a global scope (`where company_id = current company`) and sets `company_id` on create.
- The current company comes from the signed-in user. Platform admins switch company explicitly, and the switch is logged.
- Policies check branch access as well: a branch manager sees only their branches.
- Tests must prove that company A cannot read or change company B's records (see [CONTRIBUTING.md](CONTRIBUTING.md)).

A database per client (stancl/tenancy) is not needed now. Revisit if a client contractually requires separate data storage.

## Time handling

- Every branch has an IANA time zone, e.g. `Australia/Perth` for Wanneroo.
- Shifts store `starts_at` and `ends_at` as `timestamptz` (UTC). An overnight shift simply ends on the next day.
- A shift also stores `roster_date`: the local date it belongs to on the roster. A 10pm–6am shift belongs to the day it starts.
- Trading hours and templates store local wall-clock times (`time` columns) and are converted with the branch time zone.
- The UI always shows branch-local times. Never use the browser's time zone for roster logic.

## Real-time updates

- When a roster changes, the server broadcasts `RosterUpdated` on the private channel `branch.{id}.roster`.
- Other managers with that roster open reload the changed week's data through an Inertia partial reload.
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

- CI (GitHub Actions, `.github/workflows/tests.yml`) on every pull request and push to `main`: `composer run ci:check` (Vite+ lint and format, TypeScript, Pint, PHPStan, Pest) against a PostgreSQL service.
- Hosting: Laravel Forge on a DigitalOcean or AWS server, or Laravel Cloud. Managed PostgreSQL and Redis.
- Processes in production: PHP-FPM (Laravel Octane with FrankenPHP from scaling stage 3), Horizon (queues), the Laravel scheduler (cron every minute, on one server), Reverb. See [SCALABILITY.md](SCALABILITY.md) for when to split these across servers.
- Zero-downtime deploys; migrations must stay compatible with the previous release.
