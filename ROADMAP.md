# Roadmap

Work is split into phases. Each phase ends with a demo on staging. Tick items as they're merged into `main`. Scope details are in [PRD.md](PRD.md), rules in [BUSINESS_RULES.md](BUSINESS_RULES.md).

## Phase 0: project setup
- [x] Move `index.html`, `style.css`, `script.js` into `prototype/`
- [x] Create the Laravel app with the React starter kit (Inertia, TypeScript, Tailwind) in the repository root
- [x] MariaDB 12.3 locally (same engine and version as Hostinger)
- [x] Install spatie/laravel-permission: per-company roles (`company_admin`, `branch_manager`, `employee`); Horizon and Reverb wait for the VPS stage
- [x] Pint, PHPStan, Vite+ lint and format, and TypeScript checks; GitHub Actions running them plus tests
- [x] Design tokens from the prototype: Outfit font (self-hosted), cobalt theme, shift colours, light and dark ([FRONTEND.md](FRONTEND.md))
- [x] Performance guards in CI: first-load JavaScript and CSS budgets per page (`npm run size`), Lighthouse CI on key pages
- [x] `Model::preventLazyLoading()` outside production; queues `critical`, `notifications`, `default`, `heavy` run by the scheduler from cron ([SCALABILITY.md](SCALABILITY.md))
- [x] Confirm the Hostinger checks in [DEPLOYMENT.md](DEPLOYMENT.md)
- [x] Hostinger site `roaster.akshva.in`: database, folders, production `.env`, deploy key, GitHub Actions deploy workflow with rollback
- [x] First deploy over SSH (`bash deploy/deploy.sh`) and cron job in hPanel; live at https://roaster.akshva.in
- [ ] Mailbox for outgoing email (the first Super admin account is done)
- [x] Sentry for PHP and JavaScript (turned on by adding the DSNs to the production `.env`, see [DEPLOYMENT.md](DEPLOYMENT.md))
- [ ] Get answers to the open questions in [PRD.md](PRD.md)

## Phase 1: foundations
- [x] Companies, branches, trading hours, holidays (migrations, models, factories)
- [x] `BelongsToCompany` scope, with tests proving one company can't see another's data
- [x] Roles and policies: company admin, branch manager, employee
- [x] Auth: login, and invite links that a manager copies to the person (DECISIONS.md #18)
- [ ] Password reset and invites by email (need the mailbox)
- [x] Settings screens: company rules, branches, trading hours, holidays, shift templates (`/company`)
- [ ] Leave types settings
- [x] People: list, search, add, edit, archive, assign branches
- [x] Seeder with the prototype's roster (13 staff, 21–27 Dec 2026)

## Phase 2: roster core
- [x] `app/Rostering`: ShiftValidator, CoverageCalculator, HoursCalculator, with unit tests for every rule in [BUSINESS_RULES.md](BUSINESS_RULES.md) (seeded roster must give the same 3 short-rest issues as the prototype)
- [x] Week grid: rows per person, coverage row, issue list
- [x] Add, edit and delete shifts: templates, custom times, breaks, notes, duties
- [x] Day off and unavailable on the grid
- [ ] Drag to move, drop to swap (dnd-kit), with keyboard alternatives
- [ ] Day view: timeline and staff on the floor
- [x] Copy last week, clear week
- [ ] Undo
- [ ] Auto-fill
- [x] Draft, publish, published-with-changes, version snapshots
- [ ] Export CSV, Excel, PDF
- [x] Live updates between managers (polling the roster revision; Reverb later)
- [x] Multiple branches: branch switcher, people assigned to several branches, their shifts elsewhere shown greyed in their row, checks across branches (Delhi 6 has SR and Wanneroo)

## Phase 3: requests and notifications
- [x] Leave types and leave requests, with the impact preview and approve/decline
- [ ] Cover requests
- [ ] Notifications: roster published, shift changed, request decided, new request, shift reminder
- [ ] Email templates with company branding
- [ ] Web push (VAPID) and WhatsApp/SMS channel
- [ ] Notification preferences per user

## Phase 4: employee PWA
- [x] `/app` layout with bottom navigation, built for phones first
- [x] My shifts, request leave, my requests
- [ ] Ask for cover, availability, profile
- [ ] Manifest, icons, service worker, offline view of my shifts
- [ ] Push subscription and "add to home screen" help for iPhone
- [x] Dashboard for managers

## Version 1 release
- [ ] Load test with k6 on the production-sized seed; meet the response time targets in [SCALABILITY.md](SCALABILITY.md) at 2× peak
- [ ] Meet the frontend budgets in [FRONTEND.md](FRONTEND.md) on a mid-range phone and a laptop
- [ ] Accessibility check (keyboard, focus, contrast)
- [ ] Security review: policies on every route, rate limits, tenant tests
- [ ] Backups and a test restore
- [ ] Pilot with the first client, then fix what they find

## Version 2: attendance and reports
- [ ] Clock in and out (GPS, QR, optional selfie), offline queue
- [ ] Late, missed and flagged clock-ins; manager alerts
- [ ] Timesheets and weekly approval
- [ ] Reports: hours, wages, attendance, overtime
- [ ] Audit log

## Version 3: payroll and smarter scheduling
- [ ] Pay rules (weekend, night, public holiday rates)
- [ ] Payroll exports: Xero, MYOB, Tally, generic CSV
- [ ] Open shifts that staff can claim
- [ ] Auto-fill that weighs skills, preferences and cost
- [ ] Subscription billing
