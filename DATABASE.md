# Database design

MariaDB 12.3 (Hostinger's engine; MySQL-compatible), InnoDB, `utf8mb4`, connection time zone UTC. Every table has `id` (bigint), `created_at` and `updated_at` unless noted; new tables create them with `$table->datetimes()` and soft deletes with `softDeletesDatetime()`, never `timestamp` columns. Every company-owned table has `company_id` with an index and a foreign key, and uses the `BelongsToCompany` scope (see [ARCHITECTURE.md](ARCHITECTURE.md)). Soft deletes (`deleted_at`) where marked.

## Relationships

```
companies ─┬─< branches ─┬─< trading_hours
           │             ├─< rosters ─┬─< shifts >─ employees
           │             │            └─< roster_snapshots (what staff saw at each publish)
           │             └─< holidays
           ├─< users ──── employees (an employee may have a login)
           ├─< employees ─┬─< branch_employee >─ branches
           │              ├─< invitations         (invite links to create a login)
           │              ├─< availability_rules
           │              ├─< time_off            (day off / unavailable, set by a manager)
           │              ├─< leave_requests
           │              └─< attendance_records (v2)
           ├─< shift_templates
           ├─< leave_types
           └─< swap_requests >─ shifts
```

## Tables

### companies
| Column | Type | Notes |
|---|---|---|
| name | string | |
| slug | string, unique | Used in URLs and invite links |
| logo_path | string, null | |
| currency | char(3) | ISO code, e.g. `AUD`, `INR` |
| week_starts_on | smallint | 1 = Monday |
| settings | json | Rule settings: `min_rest_hours` (default 10), `min_staff` (default 2), `reminder_minutes_before` (default 120), enabled notification channels |
| status | string | `trial`, `active`, `suspended` (`App\Enums\CompanyStatus`) |
| deleted_at | datetime | Soft delete |

### branches
| Column | Type | Notes |
|---|---|---|
| company_id | fk | |
| name | string | e.g. "Wanneroo" |
| code | string, null | Short label shown on the roster, e.g. "SR" |
| timezone | string | IANA, e.g. `Australia/Perth` |
| address | string, null | |
| latitude, longitude | decimal(9,6), null | For clock-in checks (v2) |
| clock_in_radius_m | integer | Default 150 |
| min_staff | smallint, null | Overrides the company setting |
| deleted_at | datetime | Soft delete |

### trading_hours
| Column | Type | Notes |
|---|---|---|
| company_id | fk | Copied from the branch, so the company scope applies directly |
| branch_id | fk | |
| weekday | smallint | 1 = Monday … 7 = Sunday; unique with branch_id |
| opens_at | time, null | |
| closes_at | time, null | May be earlier than `opens_at` for trading past midnight |
| is_closed | boolean | |

### holidays
| Column | Type | Notes |
|---|---|---|
| company_id | fk | |
| branch_id | fk, null | Null = all branches |
| date | date | |
| name | string | e.g. "Christmas" |
| opens_at, closes_at | time, null | Special trading hours for the day |
| is_closed | boolean | |

Index: (`company_id`, `date`).

### users
Laravel's default table, plus:
| Column | Type | Notes |
|---|---|---|
| company_id | fk, null | Null only for platform admins |
| is_platform_admin | boolean | Our own team; default false. Not a role, because role assignments always belong to a company |
| phone | string, null | |
| notification_prefs | json | Channels the user wants |
| last_seen_at | timestamp, null | |

Roles come from spatie/laravel-permission in teams mode, with `company_id` as the team key (tables `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`). The three roles `company_admin` (shown as "Super admin"), `branch_manager` and `employee` are created by a migration with `company_id` null, so every company shares them; `model_has_roles.company_id` records which company a user holds a role in. Names are in `App\Enums\Role`. Each request sets the current company with `setPermissionsTeamId()` (middleware, phase 1).

### branch_user
Which branches a branch manager manages. `branch_id`, `user_id`; unique pair.

### employees
| Column | Type | Notes |
|---|---|---|
| company_id | fk | |
| user_id | fk, null | Set once the employee accepts their invite |
| first_name, last_name | string | |
| display_name | string | What the roster shows, e.g. "Gagandeep" |
| email, phone | string, null | |
| position | string | e.g. "Team member", "Manager" |
| colour | char(7) | Avatar colour |
| employment_type | string | `full_time`, `part_time`, `casual` |
| hourly_rate | decimal(8,2), null | |
| max_hours_per_week | decimal(5,2), null | Null = no limit |
| include_in_auto_fill | boolean | Default true |
| started_on | date, null | |
| status | string | `active`, `archived` |
| deleted_at | timestamp | Soft delete |

### branch_employee
Branches an employee can work at. `branch_id`, `employee_id`, `is_primary`; unique pair.

### invitations
A link a manager gives a person so they can set a password (DECISIONS.md #18). Valid 7 days; making a new link for the same person cancels the old one.
| Column | Type | Notes |
|---|---|---|
| company_id, employee_id | fk | |
| email | string, null | The address the login will use |
| role | string | Role given on accept, from `App\Enums\Role` |
| token_hash | char(64) | SHA-256 of the token in the link, unique; the token itself is never stored |
| expires_at | datetime | UTC |
| accepted_at | datetime, null | |
| created_by | fk users, null | |

### shift_templates
| Column | Type | Notes |
|---|---|---|
| company_id | fk | |
| branch_id | fk, null | Null = all branches |
| name | string | "Opening", "Midday", "Closing" |
| starts_at | time | |
| ends_at | time, null | Null when `ends_relative_to_close` is set |
| ends_relative_to_close | boolean | |
| close_offset_minutes | smallint | e.g. 30 = ends 30 minutes after closing |
| break_minutes | smallint | Default 0 |
| colour | char(7) | |
| sort_order | smallint | |

### rosters
One per branch per week.
| Column | Type | Notes |
|---|---|---|
| company_id, branch_id | fk | |
| week_start | date | Unique with branch_id |
| status | string | `draft`, `published`, `published_with_changes` |
| published_at | timestamp, null | |
| published_by | fk users, null | |
| version | integer | Increments on every publish; the snapshot for that publish has the same number |
| revision | integer | Increments on every change to the week (shift, time off, copy, clear, approved leave, publish). Open roster pages poll it every 20 s and reload the grid only when it moves |

### roster_snapshots
The shifts staff saw when a week was published. The employee app reads only these, so draft edits stay private until the next publish.
| Column | Type | Notes |
|---|---|---|
| company_id, roster_id | fk | |
| version | integer | Unique with roster_id |
| shifts | json | One row per shift: `id`, `employee_id`, `branch_id`, `kind`, `roster_date` (local), `starts_at` and `ends_at` (UTC ISO 8601), `break_minutes`, `duty_label`, `note` |
| published_by | fk users, null | |
| published_at | datetime | UTC |

### shifts
| Column | Type | Notes |
|---|---|---|
| company_id, branch_id, roster_id | fk | |
| employee_id | fk, null | Null = open shift (v3 shift bidding) |
| kind | string | `timed` or `duty` |
| roster_date | date | Local day the shift belongs to |
| starts_at, ends_at | datetime, null | UTC. Null for `duty` |
| break_minutes | smallint | Unpaid break, default 0 |
| duty_label | string, null | For `duty`, e.g. "Training" or "Manager on duty" |
| note | string, null | e.g. "kitchen" |
| shift_template_id | fk, null | Template it came from |
| created_by, updated_by | fk users | |
| deleted_at | timestamp | Soft delete, so removals can be undone and audited |

Indexes: `(roster_id)`, `(employee_id, roster_date)`, `(branch_id, roster_date)`. Check constraint (raw SQL in the migration): `ends_at > starts_at` when both are set. Overlaps for one employee are prevented in `app/Rostering` under a row lock ([SCALABILITY.md](SCALABILITY.md)).

### time_off
Days a manager marks directly on the roster.
| Column | Type | Notes |
|---|---|---|
| company_id, employee_id | fk | |
| date | date | Unique with employee_id |
| kind | string | `day_off`, `unavailable` |
| note | string, null | |
| created_by | fk users | |

### availability_rules
Recurring availability that employees set themselves.
| Column | Type | Notes |
|---|---|---|
| company_id, employee_id | fk | |
| weekday | smallint | 1–7 |
| available_from, available_to | time, null | Null for both = unavailable all day |
| effective_from, effective_to | date, null | |

### leave_types
`company_id`, `name` ("Annual", "Personal", "Sick", "Unpaid"), `is_paid`, `requires_approval`, `colour`, `sort_order`.

### leave_requests
| Column | Type | Notes |
|---|---|---|
| company_id, employee_id, leave_type_id | fk | |
| starts_on, ends_on | date | Whole days in version 1 |
| reason | text, null | |
| status | string | `pending`, `approved`, `declined`, `cancelled` |
| decided_by | fk users, null | |
| decided_at | timestamp, null | |
| decision_note | string, null | |

### swap_requests
| Column | Type | Notes |
|---|---|---|
| company_id, shift_id | fk | |
| from_employee_id, to_employee_id | fk | |
| reason | text, null | |
| colleague_response | string, null | `accepted`, `declined` (v2: the colleague answers first) |
| status | string | `pending`, `approved`, `declined`, `cancelled` |
| decided_by, decided_at | | As for leave |

### attendance_records (version 2)
| Column | Type | Notes |
|---|---|---|
| company_id, branch_id, employee_id | fk | |
| shift_id | fk, null | Null for unrostered work |
| clock_in_at, clock_out_at | datetime, null | UTC |
| clock_in_lat, clock_in_lng | decimal(9,6), null | Deleted after the retention period |
| clock_in_distance_m | integer, null | |
| method | string | `gps`, `qr`, `manual` |
| photo_path | string, null | |
| was_offline | boolean | Recorded offline and sent later |
| status | string | `open`, `submitted`, `approved` |
| approved_by, approved_at | | |

### push_subscriptions
Created by the webpush package.

### activity_log (version 2)
Created by spatie/laravel-activitylog. Records who changed which shift, roster or request, and what changed.

## Seed data

`DatabaseSeeder` creates:
- a platform admin
- the company **Delhi 6** (restaurant, currency AUD), with two branches: **SR** and **Wanneroo**, both `Australia/Perth` until confirmed (PRD open question 10)
- trading hours from the roster sheet: Mon–Thu and Sun 9am–10pm, Fri–Sat 9am–11pm, on the branch the sheet belongs to (PRD open question 9)
- the 13 staff and the 21–27 Dec 2026 roster from the prototype, so the Laravel app can be checked against it screen by screen. The 12 team members belong to the sheet's branch; Garima is assigned to both branches, and her "SR" and "Wanneroo" days are seeded as duties at those branches
- the templates Opening 8:30am–3:30pm, Midday 10:30am–3:30pm, Closing 3:30pm to 30 minutes after closing
