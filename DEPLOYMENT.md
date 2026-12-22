# Deployment: Hostinger Cloud hosting

ShiftGrid runs on Hostinger Cloud hosting for now, at **https://roaster.akshva.in**. This plan gives us PHP, MySQL, cron jobs, SSH and free SSL. It does **not** give us PostgreSQL, Redis, Node.js builds we can rely on, or processes that keep running (queue daemons, WebSocket servers). The app is set up to work within that; see [SCALABILITY.md](SCALABILITY.md), stage 1, and the move to a VPS at stage 2.

## Check on the actual plan first

Checked over SSH on 22 Dec 2026:

| Check | Answer |
|---|---|
| PHP 8.4 | Available: 8.4.29 at `/opt/alt/php84/usr/bin/php`. **The plain `php` command is 8.3**, so cron and deploy commands use the full 8.4 path. The website's PHP version is set per domain in hPanel → Advanced → PHP Configuration: choose 8.4 for `roaster.akshva.in`. |
| PHP extensions | `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `gmp`, `openssl`, `zip`, `gd`, `fileinfo`, `curl`, `iconv`, `pcntl` present. `sodium` is missing, but no installed package requires it. |
| CLI limits | `memory_limit` 2048M, no execution time limit |
| Database | **MariaDB 12.3.4**, `utf8mb4_unicode_ci`, time zone UTC, 75 connections per user. Laravel driver `mariadb`. |
| SSH | On; the deploy key `roaster_akshva_deploy` (ED25519) is added. Host key fingerprint `SHA256:H3DmgOhh1Cm/a1vJstHWGzb84eyn0t9WxXoqBF/O0sE`. |
| Cron | Set in hPanel → Advanced → Cron Jobs (no `crontab` command over SSH) |
| Symlinks | Work; other sites on this account already point `public_html` at a release folder. |
| Node.js | Not available; assets are built in GitHub Actions. |
| Shared plan | Other sites run on the same account (akshva.in, interior, solar and others) and share the plan's CPU, memory and process limits. |

The server's IP, SSH port and username are kept in GitHub secrets and the local SSH config, not in this repository.

## One-time setup

1. **Domains:** `roaster.akshva.in` is created; turn on SSL for it in hPanel. A staging subdomain (e.g. `staging-roaster.akshva.in`, with its own database) can be added later the same way.
2. **Databases:** `<user>_roaster` with user `<user>_akshva_roaster` is created. Use a long random password, kept only in `shared/.env` on the server. A staging site gets its own database and user.
3. **PHP:** select 8.4 and turn on the extensions above. Set `memory_limit` to at least 256M and `upload_max_filesize` to 10M.
4. **SSH:** turn on SSH access and add the public half of a deploy key made only for GitHub Actions. Store the private half, host, port and user as GitHub repository secrets (`DEPLOY_SSH_KEY`, `DEPLOY_HOST`, `DEPLOY_PORT`, `DEPLOY_USER`).
5. **Folders**, matching the layout the other apps on this account use, so each deploy can switch over in one step:

```
~/apps/roaster/
  releases/<date>-<git-sha>/   one folder per deploy
  shared/.env                  production settings, never in git
  shared/storage/              uploads, logs, cache files; kept between deploys
  current -> releases/<date>-<git-sha>
~/domains/roaster.akshva.in/public_html -> ~/apps/roaster/current/public
```

   Hostinger created `public_html` with a placeholder `default.php`; it is replaced by the symlink on the first deploy.

6. **Cron job** (Advanced → Cron Jobs), every minute, using the PHP CLI path found above:

```
* * * * * cd /home/<user>/apps/roaster/current && /opt/alt/php84/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

   The scheduler starts the queue worker each minute and runs reminders and clean-up ([SCALABILITY.md](SCALABILITY.md), Queues).

7. **Email:** create a mailbox such as `no-reply@akshva.in` in hPanel and use its SMTP settings.

## Production `.env`

Values that differ from `.env.example`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://roaster.akshva.in

DB_CONNECTION=mariadb
DB_HOST=localhost
DB_DATABASE=<user>_roaster
DB_USERNAME=<user>_akshva_roaster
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
MAIL_USERNAME=no-reply@akshva.in
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@akshva.in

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
8. **Check:** `curl -fsS https://roaster.akshva.in/up`. If it fails, point `current` back at the previous release.

Migrations must work with both the old and new code (see [CONTRIBUTING.md](CONTRIBUTING.md)), because step 4 runs before step 5.

## Backups

- Hostinger's own backups, plus a nightly `mysqldump` of the database copied off the server (e.g. with `spatie/laravel-backup` to Google Drive or S3-compatible storage), kept 30 days.
- Back up `shared/storage/app` (uploaded files) the same way.
- Test a restore on staging every quarter.

## Watching the plan's limits

hPanel shows CPU, memory, process and inode usage. Check it weekly, and after each new client goes live. When limits are hit at peak times, or queued notifications regularly wait more than 2 minutes, move to a VPS ([SCALABILITY.md](SCALABILITY.md), stage 2). The move needs only a copy of the database and uploads, a new `.env`, and a DNS change.
