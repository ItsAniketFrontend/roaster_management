# ShiftGrid: roster management software

ShiftGrid is a web-based employee shift scheduling (duty roster) system for businesses with one or more branches. Managers build weekly rosters, the system checks them against availability, rest-time and staffing rules, and staff see their shifts, request leave and clock in from their phones.

> "ShiftGrid" is a working name. Check that the name is free before using it publicly.

## Where things stand

| Item | Status |
|---|---|
| First client | Delhi 6, a restaurant with two branches: SR and Wanneroo |
| Clickable prototype (`index.html`, `style.css`, `script.js`) | Done. Plain HTML/CSS/JS, no backend. Holds Delhi 6's real roster for 21–27 Dec 2026 (13 staff). |
| Product requirements | [PRD.md](PRD.md) |
| Technical design | [ARCHITECTURE.md](ARCHITECTURE.md) |
| Visual design and frontend speed | [FRONTEND.md](FRONTEND.md) |
| Backend scaling | [SCALABILITY.md](SCALABILITY.md) |
| Database design | [DATABASE.md](DATABASE.md) |
| Roster rules (what the system checks) | [BUSINESS_RULES.md](BUSINESS_RULES.md) |
| Routes and endpoints | [API.md](API.md) |
| Delivery plan | [ROADMAP.md](ROADMAP.md) |
| How we work | [CONTRIBUTING.md](CONTRIBUTING.md) |
| Notes for Claude Code | [CLAUDE.md](CLAUDE.md), slash commands in [.claude/commands/](.claude/commands/) |
| Decisions made so far | [DECISIONS.md](DECISIONS.md) |

The Laravel application has not been created yet. [ROADMAP.md](ROADMAP.md), phase 0, starts there.

## Technology

| Layer | Choice |
|---|---|
| Backend | Laravel (current stable release), PHP 8.3+ |
| Admin web app | Inertia.js + React + TypeScript + Tailwind CSS |
| Employee app | Progressive web app (PWA) in the same Laravel project |
| Database | PostgreSQL 16 |
| Queues and cache | Redis, Laravel Horizon |
| Real-time updates | Laravel Reverb |
| Notifications | Laravel Notifications: email, web push, WhatsApp/SMS |
| Tests | Pest (PHP), Vitest (TypeScript) |
| Hosting | Laravel Forge on DigitalOcean or AWS, or Laravel Cloud |

The reasons for each choice are in [DECISIONS.md](DECISIONS.md).

## Looking at the prototype

Open `index.html` in a browser; there is nothing to install. Data is saved in the browser's local storage. **Shift rules → Reload original roster** puts the sample data back.

The prototype is the reference for screens and behaviour, not code to reuse directly. When the Laravel project is created, move these three files into `prototype/` so the Laravel skeleton can use the root folder.

## Running the Laravel app

This section will be filled in during phase 0. The expected steps:

```bash
git clone https://github.com/ItsAniketFrontend/roaster_management.git
cd roaster_management
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
composer run dev        # Laravel, queue worker, Vite and Reverb together
```

Requirements: PHP 8.3+, Composer 2, Node 20+, PostgreSQL 16, Redis 7.

## Repository layout (target)

```
app/                 Laravel application code (see ARCHITECTURE.md)
database/            Migrations, factories, seeders
resources/js/        React pages and components (admin and employee PWA)
routes/              web.php, api.php, channels.php
tests/               Pest feature and unit tests
prototype/           The original HTML prototype, kept for reference
*.md                 Project documents
```
