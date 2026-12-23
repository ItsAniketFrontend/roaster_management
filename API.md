# Routes and endpoints

Admin and employee pages are Inertia routes in `routes/web.php`. They return pages, not JSON, but each one is listed with the data it sends to React. A small JSON API in `routes/api.php` serves the PWA's offline actions and, later, native apps and integrations.

Conventions:
- All routes require a signed-in user unless marked **public**.
- Every route is authorised by a policy. "Manager" means a company admin, or a branch manager of the branch concerned.
- Dates are `YYYY-MM-DD`. Times in requests are branch-local `HH:MM`; times in responses are ISO 8601 with the branch's offset.
- Validation errors return 422 with Laravel's standard error shape. A stale update returns 409.

## Admin web app (Inertia)

Built in v1 core. The week is a query string, `?week=YYYY-MM-DD` (any date in the week; the page snaps it to the week start); without it the page shows the current week in the branch's time zone.

| Method | Path | Who | Purpose |
|---|---|---|---|
| GET | `/dashboard` | Manager | Requests waiting, active people, and (deferred) this week per branch: shifts, hours, wages, issues, short-staffed periods, who works today. Employees are redirected to `/app` |
| GET | `/roster` | Manager | Redirect to the first branch the user can manage |
| GET | `/branches/{branch}/roster?week=` | Manager | Week grid. Cheap props: branch, week, roster status and `revision`, abilities. Grid props (`days`, `employees`, `shifts`, `timeOff`, `leave`, `issues`, `coverage`, `templates`, `summary`, `minStaff`) are lazy, so a partial reload of `roster` alone runs no shift queries |
| POST | `/branches/{branch}/shifts` | Manager | Create a shift or duty: `{employee_id, date, kind, start, end, break_minutes, duty_label, note, shift_template_id}`; `kind` is `timed` or `duty`; branch-local `HH:MM` times |
| PATCH | `/branches/{branch}/shifts/{shift}` | Manager | Change times, break, note or person |
| DELETE | `/branches/{branch}/shifts/{shift}` | Manager | Remove a shift (soft delete) |
| POST | `/branches/{branch}/time-off` | Manager | Mark a day off or unavailable: `{employee_id, date, kind}` |
| DELETE | `/branches/{branch}/time-off/{timeOff}` | Manager | Clear it |
| POST | `/branches/{branch}/roster/copy-previous` | Manager | Copy last week's shifts into empty cells |
| POST | `/branches/{branch}/roster/clear` | Manager | Clear the week |
| POST | `/branches/{branch}/roster/publish` | Manager | Publish (or re-send) and store the snapshot staff see |
| GET | `/people` | Manager | Staff list, 40 a page, with search and an archived filter. Branch managers see people at their branches |
| POST | `/people` | Manager | Add a person; a branch manager can only add to branches they run |
| PATCH | `/people/{employee}` | Manager | Edit; branches the manager doesn't run are kept |
| POST | `/people/{employee}/archive`, `/people/{employee}/restore` | Manager | Archive or bring back |
| POST | `/people/{employee}/invitation` | Manager | Create a 7-day invite link (a new link cancels the old one) |
| GET | `/requests` | Manager | Leave requests, waiting and decided, with the shifts each one would remove |
| POST | `/leave-requests/{leaveRequest}/approve` | Manager | Approve; removes the person's shifts in the period |
| POST | `/leave-requests/{leaveRequest}/decline` | Manager | Decline with an optional note |
| GET | `/company` | Company admin | Roster rules, branches with trading hours, shift templates, holidays from 7 days ago |
| PUT | `/company/rules` | Company admin | `{min_rest_hours, min_staff, week_starts_on}` |
| PUT | `/company/branches/{branch}` | Company admin | Name, code, branch minimum staff, the 7 trading-hours rows |
| POST / DELETE | `/company/holidays`, `/company/holidays/{holiday}` | Company admin | Add or remove a holiday |
| POST / PATCH / DELETE | `/company/templates`, `/company/templates/{template}` | Company admin | Manage shift templates |

Planned, not built yet:

| Method | Path | Who | Purpose |
|---|---|---|---|
| GET | `/branches/{branch}/roster/day/{date}` | Manager | Day timeline and staff on the floor |
| POST | `/branches/{branch}/shifts/{shift}/move` | Manager | Move or swap: `{employee_id, date}` |
| POST | `/branches/{branch}/roster/auto-fill` | Manager | Run Auto-fill; returns added shift ids and remaining short periods |
| GET | `/branches/{branch}/roster/export.{csv,xlsx,pdf}` | Manager | Download the roster |
| POST | `/undo` | Manager | Undo the user's last roster change |
| POST | `/people/import` | Company admin | CSV or Excel upload |
| POST | `/swap-requests/{swapRequest}/approve`, `/decline` | Manager | Decide a cover request |
| GET | `/reports` | Manager | Hours, wages, shift mix for a week |
| POST / PATCH / DELETE | `/company/leave-types` | Company admin | Manage leave types |

## Employee PWA (Inertia, under `/app`)

| Method | Path | Purpose |
|---|---|---|
| GET | `/app` | My shifts: next shift, this week and next (published snapshots only) |
| GET | `/app/requests` | My leave requests and the form to ask for leave |
| POST | `/app/leave-requests` | Request leave: `{leave_type_id, starts_on, ends_on, reason}`; from tomorrow, at most 60 days, no overlaps; 20 a minute |
| POST | `/app/leave-requests/{leaveRequest}/cancel` | Cancel a pending request |
| GET / POST | `/invite/{token}` | **Public.** Accept an invite and set a password; 10 tries a minute |

Planned: `POST /app/swap-requests` (ask for cover), `GET / PUT /app/availability`, `GET / PUT /app/profile`.

## JSON API (`/api/v1`)

The PWA uses session auth for these (same domain). Native apps and integrations will use Sanctum tokens.

| Method | Path | Purpose |
|---|---|---|
| POST | `/api/v1/push-subscriptions` | Save the browser's web push subscription |
| DELETE | `/api/v1/push-subscriptions` | Remove it |
| GET | `/api/v1/me/shifts?from=&to=` | My published shifts (also cached offline by the PWA) |
| POST | `/api/v1/attendance/clock-in` | v2. `{shift_id?, lat, lng, accuracy_m, method, photo?, recorded_at, was_offline}` |
| POST | `/api/v1/attendance/clock-out` | v2. Same shape |
| POST | `/api/v1/auth/token` | Later. Exchange credentials for a Sanctum token (native apps) |

### Example: create a shift

```http
POST /branches/1/shifts
Content-Type: application/json

{
  "employee_id": 7,
  "roster_date": "2026-12-25",
  "kind": "timed",
  "starts_at": "08:30",
  "ends_at": "23:30",
  "break_minutes": 60,
  "note": null
}
```

The response returns the saved shift and any warnings. A blocking issue returns 422 instead:

```json
{
  "shift": { "id": 412, "roster_date": "2026-12-25", "starts_at": "2026-12-25T08:30:00+08:00", "ends_at": "2026-12-25T23:30:00+08:00", "break_minutes": 60, "paid_hours": 14 },
  "issues": [
    { "code": "SHORT_REST", "severity": "warn", "shift_id": 413, "message": "Inderjit Kaur gets only 9h rest before Sat 26 Dec" }
  ],
  "short_periods": []
}
```

## Live updates

On Hostinger, the roster page polls `GET /branches/{branch}/roster/{week}` as an Inertia partial reload of the `version` prop only, every 20 seconds while visible, and reloads `shifts` and `issues` when it changes. Rate limit: 6 polls a minute per user.

### Broadcast channels (Reverb, from the VPS stage)

| Channel | Who can join | Events |
|---|---|---|
| `private-branch.{id}.roster` | Managers of the branch | `RosterUpdated {week_start, shift_ids, by_user}` |
| `private-user.{id}` | That user | `NotificationCreated` |
