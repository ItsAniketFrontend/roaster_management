# Deployment: Hostinger Cloud hosting

ShiftGrid runs on Hostinger Cloud hosting for now. This plan gives us PHP, MySQL, cron jobs, SSH and free SSL. It does **not** give us PostgreSQL, Redis, Node.js builds we can rely on, or processes that keep running (queue daemons, WebSocket servers). The app is set up to work within that; see [SCALABILITY.md](SCALABILITY.md), stage 1, and the move to a VPS at stage 2.

## Check on the actual plan first

Before the first deploy, confirm each of these in hPanel and note the answer here:

| Check | Where | Answer |
|---|---|---|
| PHP 8.4 can be selected | Advanced → PHP Configuration | |
| PHP extensions: `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `gmp`, `sodium`, `openssl`, `zip`, `gd`, `fileinfo` | PHP Configuration → PHP extensions | |
| Database engine and version (MySQL 8 or MariaDB) | Databases → phpMyAdmin, server version | |
| SSH access is on | Advanced → SSH Access | |
| Cron can run every minute | Advanced → Cron Jobs | |
| Symlinks are allowed in the home folder | Test over SSH: `ln -s` | |
| PHP CLI path for the chosen version | SSH: `which php`, `php -v` | |

If the database is MariaDB, set `DB_CONNECTION=mariadb` and change the CI service in `.github/workflows/tests.yml` to the same MariaDB version.

## One-time setup

1. **Domains:** the production domain (e.g. `app.example.com`) and a staging subdomain (e.g. `staging.example.com`), each with SSL turned on.
2. **Databases:** one MySQL database and user for production, another for staging. Use long random passwords.
3. **PHP:** select 8.4 and turn on the extensions above. Set `memory_limit` to at least 256M and `upload_max_filesize` to 10M.
4. **SSH:** turn on SSH access and add the public half of a deploy key made only for GitHub Actions. Store the private half, host, port and user as GitHub repository secrets (`DEPLOY_SSH_KEY`, `DEPLOY_HOST`, `DEPLOY_PORT`, `DEPLOY_USER`).
5. **Folders** (one set per domain), so each deploy can switch over in one step:

```
~/domains/app.example.com/
  shiftgrid/
    releases/<git-sha>/    one folder per deploy
    shared/.env            production settings, never in git
    shared/storage/        uploads, logs, cache files; kept between deploys
    current -> releases/<git-sha>
  public_html -> shiftgrid/current/public
```

   If Hostinger won't let `public_html` be a symlink, keep `public_html` as a folder containing only an `.htaccess` that rewrites every request to `../shiftgrid/current/public`, and test it before go-live.

6. **Cron job** (Advanced → Cron Jobs), every minute, using the PHP CLI path found above:

```
* * * * * cd ~/domains/app.example.com/shiftgrid/current && php artisan schedule:run >> /dev/null 2>&1
```

   The scheduler starts the queue worker each minute and runs reminders and clean-up ([SCALABILITY.md](SCALABILITY.md), Queues).

7. **Email:** create a mailbox such as `no-reply@example.com` in hPanel and use its SMTP settings.

## Production `.env`

Values that differ from `.env.example`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.example.com

DB_CONNECTION=mysql          # or mariadb
DB_HOST=localhost            # as shown in hPanel
DB_DATABASE=u123456789_shiftgrid
DB_USERNAME=u123456789_shiftgrid
DB_PASSWORD=...

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
BROADCAST_CONNECTION=null    # live updates by polling on this plan
FILESYSTEM_DISK=local

MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=no-reply@example.com
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@example.com

LOG_CHANNEL=daily
```

Run `php artisan key:generate` once on the server for each environment; never copy keys between staging and production.

## Each deploy

Done by a GitHub Actions workflow (`.github/workflows/deploy.yml`, to be written with the staging roadmap item). Staging deploys on every push to `main`; production deploys when a version tag is pushed.

1. **Build in GitHub Actions**, not on Hostinger: `composer install --no-dev --optimize-autoloader`, `npm ci`, `npm run build`.
2. **Upload** the build to `releases/<git-sha>` with `rsync` over SSH (without `.env`, `storage/`, `node_modules/`, `tests/`).
3. **Link shared files:** `releases/<sha>/.env -> shared/.env`, `releases/<sha>/storage -> shared/storage`.
4. **Prepare:** `php artisan migrate --force`, then `php artisan optimize` (caches config, routes, views and events).
5. **Switch:** point `current` at the new release in one step (`ln -sfn`). Visitors move to the new version immediately; nobody sees a half-uploaded site.
6. **Restart the worker:** `php artisan queue:restart`, so the next scheduled worker loads the new code.
7. **Clean up:** keep the last 5 releases, delete older ones.
8. **Check:** `curl -fsS https://app.example.com/up`. If it fails, point `current` back at the previous release.

Migrations must work with both the old and new code (see [CONTRIBUTING.md](CONTRIBUTING.md)), because step 4 runs before step 5.

## Backups

- Hostinger's own backups, plus a nightly `mysqldump` of the database copied off the server (e.g. with `spatie/laravel-backup` to Google Drive or S3-compatible storage), kept 30 days.
- Back up `shared/storage/app` (uploaded files) the same way.
- Test a restore on staging every quarter.

## Watching the plan's limits

hPanel shows CPU, memory, process and inode usage. Check it weekly, and after each new client goes live. When limits are hit at peak times, or queued notifications regularly wait more than 2 minutes, move to a VPS ([SCALABILITY.md](SCALABILITY.md), stage 2). The move needs only a copy of the database and uploads, a new `.env`, and a DNS change.
