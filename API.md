# Routes and endpoints

Admin and employee pages are Inertia routes in `routes/web.php`. They return pages, not JSON, but each one is listed with the data it sends to React. A small JSON API in `routes/api.php` serves the PWA's offline actions and, later, native apps and integrations.

Conventions:
- All routes require a signed-in user unless marked **public**.
- Every route is authorised by a policy. "Manager" means a company admin, or a branch manager of the branch concerned.
- Dates are `YYYY-MM-DD`. Times in requests are branch-local `HH:MM`; times in responses are ISO 8601 with the branch's offset.
- Validation errors return 422 with Laravel's standard error shape. A stale update returns 409.

## Admin web app (Inertia)

| Method | Path | Who | Purpose |
|---|---|---|---|
| GET | `/dashboard` | Manager | Today, figures, needs attention, coverage for the next 7 days |
| GET | `/branches/{branch}/roster/{week?}` | Manager | Week grid. Props: employees, shifts, time off, pending leave, issues, short periods, roster status |
| GET | `/branches/{branch}/roster/{week}/day/{date}` | Manager | Day timeline and staff on the floor |
| POST | `/branches/{branch}/shifts` | Manager | Create a shift (template or custom times, break, note, duty) |
| PATCH | `/shifts/{shift}` | Manager | Change times, break, note, person; send `updated_at` to detect stale edits |
| DELETE | `/shifts/{shift}` | Manager | Remove a shift (soft delete) |
| POST | `/shifts/{shift}/move` | Manager | Move or swap: `{employee_id, roster_date}` |
| POST | `/branches/{branch}/roster/{week}/auto-fill` | Manager | Run Auto-fill; returns added shift ids and remaining short periods |
| POST | `/branches/{branch}/roster/{week}/copy-previous` | Manager | Copy last week's shifts into empty cells |
| DELETE | `/branches/{branch}/roster/{week}/shifts` | Manager | Clear the week |
| POST | `/branches/{branch}/roster/{week}/publish` | Manager | Publish and notify |
| GET | `/branches/{branch}/roster/{week}/export.{csv,xlsx,pdf}` | Manager | Download the roster |
| POST | `/employees/{employee}/time-off` | Manager | Mark a day off or unavailable |
| DELETE | `/time-off/{timeOff}` | Manager | Clear it |
| POST | `/undo` | Manager | Undo the user's last roster change |
| GET | `/people` | Manager | Staff list with search |
| POST | `/people` | Company admin | Add a person, optionally send an invite |
| PATCH | `/people/{employee}` | Company admin | Edit |
| POST | `/people/{employee}/archive` | Company admin | Archive |
| POST | `/people/import` | Company admin | CSV or Excel upload |
| GET | `/requests` | Manager | Pending and decided leave and cover requests |
| POST | `/leave-requests/{leaveRequest}/approve` | Manager | Approve; returns shifts removed |
| POST | `/leave-requests/{leaveRequest}/decline` | Manager | Decline with an optional note |
| POST | `/swap-requests/{swapRequest}/approve` | Manager | Approve |
| POST | `/swap-requests/{swapRequest}/decline` | Manager | Decline |
| GET | `/reports` | Manager | Hours, wages, shift mix for a week |
| GET | `/settings` | Company admin | Company, branches, trading hours, holidays, templates, rules, leave types |
| PUT | `/settings/company` | Company admin | Update company settings |
| PUT | `/branches/{branch}/trading-hours` | Company admin | Replace the 7 weekday rows |
| POST / PATCH / DELETE | `/holidays`, `/shift-templates`, `/leave-types` | Company admin | Manage lists |

## Employee PWA (Inertia, under `/app`)

| Method | Path | Purpose |
|---|---|---|
| GET | `/app` | My shifts: next shift, this week and next (published weeks only) |
| GET | `/app/requests` | My leave and cover requests |
| POST | `/app/leave-requests` | Request leave: `{leave_type_id, starts_on, ends_on, reason}` |
| POST | `/app/leave-requests/{leaveRequest}/cancel` | Cancel a pending request |
| POST | `/app/swap-requests` | Ask for cover: `{shift_id, to_employee_id, reason}` |
| GET / PUT | `/app/availability` | View and set recurring availability |
| GET / PUT | `/app/profile` | Contact details and notification preferences |
| GET | `/invite/{token}` | **Public.** Accept an invite and set a password |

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
