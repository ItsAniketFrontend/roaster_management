# Product requirements

## The problem

Businesses with 20 to 100+ hourly staff (stores, restaurants, hotels, clinics, security firms) still build duty rosters in Excel or on paper. That leads to:

- double bookings and shift overlaps
- hours with too few staff on the floor
- staff rostered on days they said they can't work
- too little rest between a late close and an early open
- last-minute absences that nobody notices until the shift starts
- no reliable record of hours worked for payroll

## The product

A roster system where a manager builds the week on a drag-and-drop grid, the system flags every clash and staffing gap as it happens, and staff receive their roster, request leave, swap shifts and clock in from their phones.

**First client:** Delhi 6, a restaurant with two branches, SR and Wanneroo, about 13 staff. Their current Excel roster is loaded in the prototype.

It is sold as **customised** software: each client gets their own trading hours, shift templates, staffing minimums, rest rules, leave types and branding.

## Who uses it

| Role | Who they are | What they do |
|---|---|---|
| Platform admin | Our team | Create client companies, manage subscriptions, support clients. Never visible to clients. |
| Company admin (shown as "Super admin") | Business owner or HR | Everything in their company: branches, staff, rules, all rosters, reports |
| Branch manager | Store or site manager | Rosters, requests and attendance for their own branches |
| Employee | Hourly staff | See own shifts, request leave or cover, clock in and out, set availability |

## Features by release

Release details and order are in [ROADMAP.md](ROADMAP.md). "Prototype" means the screen exists in the HTML prototype.

### Version 1: rostering (MVP)

**Company and branches**
- Company profile: name, logo, currency, week start day, time zone.
- Branches with address, time zone and trading hours for each weekday, including closed days.
- Public holidays with optional special trading hours. *(prototype: labels only)*
- Staff who work at more than one branch. Each branch has its own roster; a person's shifts at other branches appear in their row, greyed out and read-only, and every check (overlap, rest, maximum hours) counts all branches. Needed from the start because the first client's manager splits her week between SR and Wanneroo.
- Branch switcher in the top bar, plus a combined "All branches" view for company admins.

**Staff**
- Add, edit and archive staff: name, phone, email, position, colour, hourly rate, maximum hours a week (optional), which branches they work at. *(prototype)*
- Invite staff by email or WhatsApp link; they set their own password.
- Bulk import from CSV or Excel.

**Roster**
- Weekly grid, one row per person, one column per day. *(prototype)*
- Add a shift from a template (opening, midday, closing) or with custom start, end and break. *(prototype)*
- All-day duties with a label and no hours, e.g. "Training". *(prototype; it currently shows Garima's SR and Wanneroo days as duties, which will become entries at those branches)*
- Notes on a shift, e.g. "kitchen", "chat section". *(prototype)*
- Mark a day as "Day off" or "Unavailable". *(prototype)*
- Drag a shift to move it; drop it on another shift to swap the two. *(prototype)*
- Copy last week, clear week, undo. *(prototype)*
- Day view: timeline of everyone's shifts and a count of staff on the floor every 30 minutes. *(prototype)*
- Coverage row: periods with fewer than the minimum number of staff. *(prototype)*
- Issues list with every rule broken, each linked to the shift that breaks it. *(prototype)*
- Auto-fill: fill short-staffed periods from templates, giving shifts to whoever has the fewest hours and no clash. *(prototype)*
- Draft, publish and "changes not published" states. Publishing notifies everyone affected. *(prototype)*
- Export to CSV/Excel and a printable PDF. *(prototype: CSV)*

**Requests**
- Employees request leave (annual, personal, sick, unpaid; types set per company). *(prototype)*
- Employees ask a named colleague to cover a shift. *(prototype)*
- Managers approve or decline, seeing the impact first, e.g. "2 rostered shifts in this period". *(prototype)*
- Approved leave removes the affected shifts and re-runs the coverage check.

**Employee app (PWA)**
- My shifts this week and next, with the next shift highlighted. *(prototype)*
- Request leave, ask for cover, see request status. *(prototype)*
- Set recurring availability, e.g. "can't work Thursdays".
- Push notifications: roster published, shift changed, request decided, reminder before a shift.
- Installable to the home screen.

**Dashboard** *(prototype)*
- Who is rostered today, who is on now, short-staffed periods, issues, waiting requests, wages this week.

### Version 2: attendance and reports
- Clock in and out from the PWA, checked against the branch's location and radius; optional QR code at the branch and selfie photo.
- Timesheets: rostered hours against actual hours, late arrivals, early finishes, missed clock-ins.
- Manager approves timesheets each week.
- Reports: hours per person, wages by branch, day and person, overtime, attendance.
- Audit log of every roster change and who made it.

### Version 3: payroll and smarter scheduling
- Payroll export: Xero and MYOB (Australia), Tally (India), generic CSV.
- Pay rules: penalty rates for weekends, nights and public holidays.
- Shift bidding: open shifts that staff can claim.
- Auto-fill that also weighs skills, preferences and cost.
- Labour cost against a sales target.

## Out of scope for now
- Native iOS and Android apps. The PWA comes first; the API is designed so native apps can be added later.
- Running payroll itself (we export to payroll software instead).
- Biometric attendance devices.

## Quality requirements
- The roster grid for 50 people × 7 days opens in under 2 seconds on a normal laptop.
- Works on phones 360px wide and up; employee screens are designed for phones first.
- Every roster change can be undone, and is logged from version 2.
- One client can never see another client's data. Every query is limited to the signed-in company.
- Times are stored with the branch time zone; overnight shifts (e.g. 10pm–6am) work.
- Accessible: keyboard use, visible focus, readable contrast (WCAG 2.1 AA).

## Open questions

These come from the first client's roster and need answers before building the related parts.

1. ~~What do "SR" and "Wanneroo" mean in Garima's row?~~ **Answered:** they are the two branches of the client's restaurant, Delhi 6. Garima's cells say which branch she manages that day.
2. Are Friday and Saturday 9am–11pm every week, or only on 25 and 26 December?
3. What minimum rest between shifts does the client need? The prototype uses 10 hours.
4. How many staff must be on the floor at once, and does it change during the day?
5. Real hourly rates and maximum hours, if wages and overtime should be shown.
6. Does the client need penalty rates (e.g. an Australian award) in version 1, or only a wage estimate?
7. What do the red, blue and green name colours on the client's sheet mean?
8. Pricing: per company, per branch or per employee per month? This affects how billing is built.
9. Which branch is the 21–27 Dec roster sheet for, SR or Wanneroo? Does the other branch have its own sheet, and can we get it?
10. What does "SR" stand for (the full branch name), and what are each branch's address and trading hours? Are both in Perth (`Australia/Perth`)?
11. On Garima's SR and Wanneroo days, does she work set hours, or is she simply "at that branch all day"?
12. Do other staff move between the two branches, or only Garima?
