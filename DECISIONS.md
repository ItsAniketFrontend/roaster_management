# Decisions

Each entry records what was decided and why, so later changes start from the same reasoning. Add new decisions at the bottom; don't rewrite old ones. If a decision changes, add a new entry that replaces it.

## 1. Laravel for the backend
**Decided:** Laravel, PHP 8.3+.
**Why:** Most of the product is forms, rules, approvals, notifications and reports, and Laravel includes auth, queues, mail, notifications, scheduling and validation. Developers are easy to hire in India and hosting is cheap.
**Considered:** Node.js with NestJS. It would let frontend and backend share TypeScript, but needs more setup for the same features.

## 2. Inertia.js with React for the admin app
**Decided:** Inertia + React + TypeScript, not Blade or Livewire.
**Why:** The roster grid needs rich interaction (drag and drop, timelines, instant checks) that React handles well, and the prototype's screens map directly onto React components. Inertia avoids building and securing a separate API for the admin.
**Considered:** Livewire (simpler, but the drag-and-drop grid would be harder); Filament (fast for settings and lists, but no fit for the roster grid). Filament can still be used later for the platform admin panel.

## 3. A PWA for employees, not a native app
**Decided:** The employee app is a PWA in the same Laravel project.
**Why:** Staff mainly view shifts, send requests and clock in, which a PWA does well. One code base, no app store review, and updates reach everyone on deploy.
**Trade-offs accepted:** No automatic clock-in on arrival or background location; iPhone users install from Safari, and push works only after that (iOS 16.4+); no App Store listing.
**Revisit when:** a client needs geofenced automatic clock-in or an App Store listing. A native app (Flutter or React Native) would then use the `/api/v1` endpoints.

## 4. PostgreSQL
**Decided:** PostgreSQL 16.
**Why:** `timestamptz` and good date/time functions suit shift times across time zones; `jsonb` for settings; check constraints.
**Considered:** MySQL 8, which would also work.

## 5. One database shared by all clients
**Decided:** Shared tables with `company_id` and a global scope.
**Why:** Simplest to run, migrate and back up while there are few clients.
**Revisit when:** a client requires separate data storage, or one client's size affects the others.

## 6. Shifts stored as UTC timestamps plus a roster date
**Decided:** `starts_at`/`ends_at` as `timestamptz`, plus `roster_date` for the local day.
**Why:** Overnight shifts and daylight-saving changes work without special cases; the roster still groups by the local day.

## 7. Coverage measured as staff on the floor per 30 minutes
**Decided:** Coverage compares the number of people working in each 30-minute slot of trading hours against a minimum.
**Why:** The first client's roster uses many different start and end times (8:30–3:30, 10:30–3:30, 5:30–10, 6–9), so counting fixed shift types doesn't reflect real staffing. Their roster meets a minimum of 2 throughout, which this method confirms.

## 8. Most rules warn rather than block
**Decided:** Only impossible situations block (invalid times, overlapping shifts for one person, archived staff). Everything else is a warning that stays visible until fixed.
**Why:** Managers sometimes need to break a rule deliberately (e.g. short rest over a holiday weekend). Blocking would push them back to Excel.

## 9. Working name "ShiftGrid"
**Decided:** "ShiftGrid" is a placeholder.
**Why:** Needed something for the prototype. Check trademarks and domains before using it publicly.

## 10. shadcn/ui components restyled with our tokens
**Decided:** Use the shadcn/ui (Radix) components that come with the Laravel React starter kit, restyled with the prototype's tokens.
**Why:** Accessible dialogs, menus and inputs out of the box; the code lives in our repo, so it can be styled freely and adds no heavy runtime.

## 11. Scale by adding servers, in stages
**Decided:** Stateless app servers, Redis for shared state, queues for slow work; add load balancing, Octane, a read replica and partitioning only when monitoring shows the need ([SCALABILITY.md](SCALABILITY.md)).
**Why:** Keeps launch costs low while making sure no code needs rewriting to grow to thousands of companies.

## 12. Multiple branches in version 1
**Decided:** People working across branches, and checks across branches, move from version 2 into version 1.
**Why:** The first client, Delhi 6, has two branches (SR and Wanneroo), and their manager splits her week between them. Without this, a clash between her two branches couldn't be caught.
## 13. Keep the starter kit's tooling
**Decided:** Keep what the Laravel 13 React starter kit installs: Fortify for authentication, Wayfinder for typed routes in TypeScript, Vite+ (Oxlint and Oxfmt) for frontend lint and format instead of ESLint and Prettier, and Larastan for static analysis. Tests run on in-memory SQLite; development, CI setup and production use PostgreSQL.
**Why:** These are the kit's defaults and are maintained with Laravel, so upgrades stay simple. Vite+ is much faster than ESLint and Prettier.
**Watch:** SQLite tests can't catch PostgreSQL-only behaviour (`timestamptz`, exclusion constraints, `jsonb` queries). When the first such feature arrives, run the tests on PostgreSQL in CI.

## 14. Host on Hostinger Cloud hosting, with MySQL
**Decided:** Production runs on Hostinger Cloud hosting. That means MySQL (or Hostinger's MariaDB) instead of PostgreSQL; database-driven cache, sessions and queue instead of Redis; a queue worker started by the scheduler from a once-a-minute cron job instead of Horizon; and live roster updates by polling every 20 seconds instead of Reverb. Shift times are stored as UTC `datetime`. Setup is in [DEPLOYMENT.md](DEPLOYMENT.md).
**Replaces:** entry 4 (PostgreSQL), the `timestamptz` part of entry 6, the Redis part of entry 11, and the PostgreSQL parts of entry 13.
**Why:** This is the hosting already in use. It costs little and covers the first clients. Cloud hosting provides no PostgreSQL, Redis or long-running processes, so the design must work without them.
**Trade-offs accepted:** Notifications can wait up to about a minute. Other managers see roster changes within 20 seconds, not instantly. "No overlapping shifts" is enforced in code under a row lock rather than by the database. Plan limits on CPU, memory and processes cap how many clients fit.
**Update (22 Dec 2026):** Hostinger's database is MariaDB 12.3, so the app uses Laravel's `mariadb` driver and CI tests against MariaDB 12.3.
**Revisit when:** any trigger in [SCALABILITY.md](SCALABILITY.md), stage 1 is reached. Then move to a VPS and switch on Redis, Horizon and Reverb through `.env`. The code is written against Laravel's interfaces so that the move needs no code changes. Stay on MySQL on the VPS to avoid a database migration.

## 15. No public sign-up
**Decided:** Fortify's registration feature is off: no "Sign up" link, and `/register` returns 404. The Super admin adds people, and they get access through invites ([PRD.md](PRD.md), Staff).
**Why:** ShiftGrid holds a company's staff and roster data, so strangers must not be able to create accounts on the live site.

## 16. Roles per company; platform admin is a flag
**Decided:** spatie/laravel-permission runs in teams mode with `company_id` as the team. The three company roles are shared by all companies and created by a migration, and each assignment records its company. Platform admin is `users.is_platform_admin`, not a role.
**Why:** The same person can be a branch manager in one company and an employee in another, and a role given in one company must never apply in another. The package requires every assignment to have a company, which platform admins don't have.

## 17. Our own bundle-size check; Sentry loaded lazily
**Decided:** A short script (`scripts/check-bundle-size.mjs`) reads Vite's manifest and checks each page's first-load JavaScript and CSS against the budgets, instead of the size-limit package. The browser Sentry SDK is loaded with a dynamic import when the browser is idle, and only when a DSN is set.
**Why:** Vite names chunks with hashes and pages share chunks, so "what does this page load first" has to come from the manifest; size-limit would check file globs, not pages. The script needs no dependency. The part of the Sentry SDK we use (errors and tracing) is about 56 KB gzipped; loading it later keeps it out of every page's budget.
**Trade-off:** errors in the first moments after a page load, before Sentry has loaded, are not reported.

## 18. Invite links stand in for the email check
**Decided:** A manager makes a one-time invite link for a team member (People → Invite) and sends it however they like, such as WhatsApp. Opening it lets the person choose an email and password. Their account is marked as email-verified, gets the employee role in that company and is linked to their team-member record. Links last 7 days. Only a SHA-256 of the token is stored, and a new link cancels the old one.
**Why:** Restaurant staff are often reached by phone, not email. Asking them to verify an email before they can see their shifts would stop most of them. The manager handing over the link is the proof of who they are.
**Trade-off:** The email address is not proven. A typo means password-reset emails go to the wrong place until a manager or the person fixes it. Revisit when invites are sent by email: then the link proves the address too.
