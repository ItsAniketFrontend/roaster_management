# ShiftGrid: roster management software

ShiftGrid is a web-based employee shift scheduling (duty roster) system for businesses with one or more branches. Managers build weekly rosters, the system checks them against availability, rest-time and staffing rules, and staff see their shifts, request leave and clock in from their phones.

> "ShiftGrid" is a working name. Check that the name is free before using it publicly.

## Where things stand

| Item | Status |
|---|---|
| First client | Delhi 6, a restaurant with two branches: SR and Wanneroo |
| Clickable prototype ([prototype/](prototype/)) | Done. Plain HTML/CSS/JS, no backend. Holds Delhi 6's real roster for 21–27 Dec 2026 (13 staff). |
| Product requirements | [PRD.md](PRD.md) |
| Technical design | [ARCHITECTURE.md](ARCHITECTURE.md) |
| Visual design and frontend speed | [FRONTEND.md](FRONTEND.md) |
| Backend scaling | [SCALABILITY.md](SCALABILITY.md) |
| Hosting and deploys (Hostinger) | [DEPLOYMENT.md](DEPLOYMENT.md) |
| Database design | [DATABASE.md](DATABASE.md) |
| Roster rules (what the system checks) | [BUSINESS_RULES.md](BUSINESS_RULES.md) |
| Routes and endpoints | [API.md](API.md) |
| Delivery plan | [ROADMAP.md](ROADMAP.md) |
| How we work | [CONTRIBUTING.md](CONTRIBUTING.md) |
| Notes for Claude Code | [CLAUDE.md](CLAUDE.md), slash commands in [.claude/commands/](.claude/commands/) |
| Decisions made so far | [DECISIONS.md](DECISIONS.md) |

The Laravel application is set up from the official React starter kit (login, registration, profile settings). The roster features come next, in the order in [ROADMAP.md](ROADMAP.md).

## Technology

| Layer | Choice |
|---|---|
| Backend | Laravel 13, PHP 8.4 |
| Admin web app | Inertia.js 3 + React 19 + TypeScript + Tailwind CSS 4 |
| Employee app | Progressive web app (PWA) in the same Laravel project |
| Database | MariaDB 12.3 (Hostinger's engine) |
| Queues and cache | Database driver, worker run by cron (Redis and Horizon once on a VPS) |
| Real-time updates | Polling every 20 seconds (Laravel Reverb once on a VPS) |
| Notifications | Laravel Notifications: email, web push, WhatsApp/SMS |
| Tests and checks | Pest 5, PHPStan (Larastan), Pint; Vite+ lint and format, TypeScript |
| Hosting | Hostinger Cloud hosting ([DEPLOYMENT.md](DEPLOYMENT.md)); a VPS when we outgrow it |

The reasons for each choice are in [DECISIONS.md](DECISIONS.md).

## Looking at the prototype

Open `prototype/index.html` in a browser; there is nothing to install. Data is saved in the browser's local storage. **Shift rules → Reload original roster** puts the sample data back.

The prototype is the reference for screens and behaviour, not code to reuse directly. It lives in `prototype/` so the Laravel skeleton can use the root folder.

## Running the Laravel app

```bash
git clone https://github.com/ItsAniketFrontend/roaster_management.git
cd roaster_management
composer install
npm install
cp .env.example .env    # then set DB_PASSWORD
php artisan key:generate
mysql -u root -p -e "CREATE DATABASE shiftgrid CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php artisan migrate --seed
composer run dev        # Laravel server, queue worker, logs and Vite together
```

Requirements: PHP 8.4, Composer 2, Node 22+, MariaDB 12.3. On Windows, Laravel Herd provides PHP and Composer.

Tests don't need MariaDB; they use in-memory SQLite.

Checks: `composer run ci:check` runs everything CI runs.

## Repository layout

```
app/                 Laravel application code (see ARCHITECTURE.md)
database/            Migrations, factories, seeders
resources/js/        React pages and components (admin and employee PWA)
routes/              web.php, api.php, channels.php
tests/               Pest feature and unit tests
prototype/           The original HTML prototype, kept for reference
*.md                 Project documents
```
