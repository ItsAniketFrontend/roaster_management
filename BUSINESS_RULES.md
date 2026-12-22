# Business rules

These are the rules the system checks and applies. They live in `app/Rostering` (see [ARCHITECTURE.md](ARCHITECTURE.md)). The HTML prototype implements the version 1 rules; check the Laravel app's behaviour against it.

Numbers below are **defaults**. Each company can change them in settings.

## Definitions

- **Shift:** one person working at one branch from a start time to an end time, with an optional unpaid break. It belongs to the local date it starts on (`roster_date`).
- **Duty:** an all-day assignment with a label and no hours, e.g. "Training". It counts as working that day but adds no hours and no staff to coverage. A duty can belong to a branch, e.g. "Manager on duty at SR" when no hours are set (see [PRD.md](PRD.md), open question 11).
- **Branch:** one restaurant or site. The first client, Delhi 6, has two: SR and Wanneroo. Every shift and duty belongs to exactly one branch.
- **Paid hours** = end − start − unpaid break.
- **Trading hours:** when a branch is open on a given date. A holiday's own hours replace the weekday's.
- **On the floor:** someone whose shift covers the whole of a 30-minute slot. Breaks are ignored, because their timing isn't recorded.

## Checks on shifts

Each check returns an issue with a code, a severity and a message. **Block** stops the save. **Warn** saves the shift but shows the issue in the roster's issue list and on the shift, until it's fixed.

| Code | Severity | Condition | Message example |
|---|---|---|---|
| `INVALID_TIMES` | Block | End is not after start, or the shift is longer than 16 hours | "End time must be after the start time" |
| `OVERLAP` | Block | The same person has another shift whose times overlap, at any branch | "Overlaps Gajalpreet's 8:30am–3:30pm shift at SR" |
| `DOUBLE_SHIFT` | Warn | Two separate shifts for one person on the same day | "Amarpreet has 2 shifts on Fri 25 Dec" |
| `ON_LEAVE` | Warn | Approved leave covers the day | "Kushal is on annual leave but rostered on Tue 22 Dec" |
| `UNAVAILABLE` | Warn | The day is marked unavailable or day off, or falls outside the person's availability rules | "Jaspreet Kaur is marked unavailable but rostered on Thu 24 Dec" |
| `SHORT_REST` | Warn | Less than `min_rest_hours` (default 10) between the end of one shift and the start of the next | "Inderjit Kaur gets only 9h rest before Sat 26 Dec" |
| `OVER_MAX_HOURS` | Warn | Paid hours in the roster week exceed `max_hours_per_week` (when one is set) | "Amarpreet: 56.5h in week of 21 Dec, 8.5h over the 48h limit" |
| `OUTSIDE_TRADING` | Warn | The shift starts more than 2 hours before opening or ends more than 2 hours after closing | "Shift ends 2.5h after closing" |
| `ARCHIVED_EMPLOYEE` | Block | The employee is archived | |

Notes:
- `SHORT_REST` compares with the previous and next shift, including those in neighbouring weeks and at other branches.

## People who work at more than one branch

- Each branch has its own roster. A person appears on every branch roster they are assigned to.
- On one branch's roster, the person's shifts and duties at other branches show in their row, greyed out with the branch code (e.g. "SR"), and can't be edited there. Clicking one opens that branch's roster.
- `OVERLAP`, `DOUBLE_SHIFT`, `SHORT_REST` and `OVER_MAX_HOURS` count shifts at all branches. A person can't be put on two branches at overlapping times.
- Coverage counts only the branch's own shifts: someone at SR doesn't count towards Wanneroo's staff on the floor.
- Auto-fill only picks people assigned to the branch, and treats their shifts elsewhere as busy time.
- Leave and availability apply to the person, so they affect every branch.
- Hours and wages reports can be split by branch; a person's weekly total includes all branches.
- Pending leave is not an issue, but the cell shows "Leave requested" so the manager knows.
- A warning cannot be dismissed. It stays until the roster changes so the rule is met. Managers can still publish with warnings (see Publishing).

## Coverage

1. For each date, split trading hours into 30-minute slots, e.g. 9:00–9:30 … 21:30–22:00.
2. For each slot, count the timed shifts that cover the whole slot.
3. A slot is **short** when the count is below `min_staff` (branch setting, else company setting; default 2).
4. Adjacent short slots join into one **short-staffed period**, e.g. "Tue 22 Dec, 9am–10:30am, 1 short" (the number is the largest shortfall in the period).
5. A closed day has no slots and no gaps.

The roster's coverage row, the dashboard and Auto-fill all use these periods.

## Auto-fill

Auto-fill only adds shifts; it never moves or removes existing ones. For each day of the week, in order:

1. Find the short slots. If there are none, go to the next day.
2. Score each shift template by the total shortfall it would cover on that day. A template ending "30 minutes after closing" uses that day's closing time.
3. Take the highest-scoring template. Candidates are active employees who work at the branch, are included in auto-fill, and would get no issue from the shift checks.
4. Give the shift to the candidate with the fewest paid hours that week, rotating between equal candidates so the same person isn't always chosen first.
5. If nobody fits, try the next-best template. If no template can be filled, stop for that day.
6. Repeat from step 1, up to 60 shifts a day.

The result reports how many shifts were added and which short periods remain. The whole operation can be undone in one step. Rosters with more than 100 employees run it as a queued job.

## Publishing

- A roster starts as **draft**. Employees can't see draft weeks (the prototype shows them with a "Draft" label; the product hides them).
- **Publish** makes the week visible and notifies everyone with a shift that week. If there are short periods or issues, the manager confirms first: "This week still has 3 issues and 1 short-staffed period".
- Any change to a published week sets it to **published with changes**. Employees keep seeing the published version until the manager publishes again; then only the people whose shifts changed are notified, with what changed.
- Each publish increases `version` and keeps a snapshot, so "what did staff see on Tuesday?" can be answered.

## Leave requests

- An employee can request leave from tomorrow onwards. Overlapping requests from the same person are refused.
- When a manager opens a request they see: how many of the person's shifts fall in the period, and who else is on approved leave then.
- **Approve:** status becomes approved; the person's shifts in that period are removed (soft deleted) and listed in the confirmation, and coverage is recalculated. If the week was published, it becomes "published with changes".
- **Decline:** status becomes declined, with an optional note to the employee.
- The employee can cancel a pending request. Cancelling approved leave needs a manager.

## Cover (swap) requests

- An employee asks a named colleague to take one of their future shifts.
- Version 1: a manager approves or declines; the card shows whether the colleague would get any issue (e.g. short rest).
- Version 2: the colleague accepts or declines first, then a manager approves.
- **Approve:** the shift moves to the colleague; both are notified.
- A shift can only have one pending cover request.

## Moving and swapping shifts on the grid

- Dragging a shift to an empty cell moves it to that person and date, keeping its times.
- Dropping it on a cell that already has a shift swaps the two shifts.
- The checks run on the result; blocking issues cancel the move with a message.

## Hours and wages

- Paid hours per shift = end − start − unpaid break. Duties count 0 hours.
- Wage estimate = paid hours × hourly rate. No penalty rates in version 1; they are in version 3 (see [PRD.md](PRD.md), open question 6).
- Weekly totals use the roster week (week start set per company, default Monday).

## Attendance (version 2)

- Clock-in is allowed from 15 minutes before the shift starts until the shift ends.
- GPS check: the distance between the phone and the branch must be within `clock_in_radius_m`. If it isn't, the employee can still clock in, but the record is flagged for the manager.
- Late = clocked in more than 5 minutes after the start. Missed = no clock-in 15 minutes after the start; the branch manager gets a push notification.
- A clock-out more than 4 hours after the shift ends is flagged. An open clock-in is closed automatically at the shift's end and flagged.
- Timesheet hours are the approved actual times minus the break.
