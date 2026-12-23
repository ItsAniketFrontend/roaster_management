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

Status as of 23 Dec 2026: steps 1–6 and 8 are done and v1 core is live; step 7 (email) is waiting. GitHub secrets (step 5) are optional.

1. **Domain:** `roaster.akshva.in`, PHP 8.4, SSL on. *(done)* A staging subdomain (e.g. `staging-roaster.akshva.in`, with its own database and folder) can be added later the same way.
2. **Database:** `<user>_roaster` with user `<user>_akshva_roaster`. *(done)* The password is kept only in `shared/.env` on the server. **To do:** change it to a long random one, then update `shared/.env`.
3. **SSH:** deploy key `roaster_akshva_deploy` (ED25519, no passphrase, used only by GitHub Actions) added in hPanel. *(done)* The private half is on the developer's machine at `~/.ssh/roaster_akshva_deploy` and in GitHub secrets.
4. **Folders and settings** *(done)*, matching the layout the other apps on this account use:

```
~/apps/roaster/
  releases/<date>-<time>-<git-sha>/   one folder per deploy, newest 5 kept
  shared/.env                         production settings (chmod 600), never in git
  shared/storage/                     uploads, logs, cache files; kept between deploys
  current -> releases/<...>           the live release
  previous_release                    used by deploy/rollback.sh
~/domains/roaster.akshva.in/public_html -> ~/apps/roaster/current/public
```

   Hostinger created `public_html` as a folder with a placeholder `default.php`. The first deploy renamed it to `public_html_old_<date>` and put the link in its place.

   **SSH alias** on each machine that deploys, in `~/.ssh/config` (values from hPanel → SSH Access; they stay out of this repository):

```
Host roaster-akshva
    HostName <server IP>
    Port <SSH port>
    User <SSH username>
    IdentityFile ~/.ssh/roaster_akshva_deploy
    IdentitiesOnly yes
```

   Check the server's fingerprint on first connection: ED25519 `SHA256:H3DmgOhh1Cm/a1vJstHWGzb84eyn0t9WxXoqBF/O0sE`.

5. **GitHub repository secrets** *(optional, only for deploying from GitHub Actions)* (Settings → Secrets and variables → Actions):

| Secret | Value |
|---|---|
| `DEPLOY_SSH_KEY` | The whole private key file `~/.ssh/roaster_akshva_deploy`, including the BEGIN and END lines |
| `DEPLOY_KNOWN_HOSTS` | The server's host key line (from `ssh-keyscan -p <port> -t ed25519 <ip>`; fingerprint `SHA256:H3DmgOhh1Cm/a1vJstHWGzb84eyn0t9WxXoqBF/O0sE`) |
| `DEPLOY_HOST` | Server IP from hPanel → SSH Access |
| `DEPLOY_PORT` | SSH port from hPanel → SSH Access |
| `DEPLOY_USER` | SSH username from hPanel → SSH Access |

6. **Cron job** *(done; checked on 22 Dec 2026: a queued job was picked up within 30 seconds)* (hPanel → Advanced → Cron Jobs → Custom, every minute):

```
/opt/alt/php84/usr/bin/php /home/<user>/apps/roaster/current/artisan schedule:run
```

   The scheduler starts a queue worker each minute (defined in `routes/console.php`) and runs clean-up tasks ([SCALABILITY.md](SCALABILITY.md), Queues).

7. **Email:** create a mailbox such as `no-reply@akshva.in` in hPanel, then in `shared/.env` set `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.hostinger.com`, `MAIL_PORT=465`, `MAIL_SCHEME=smtps`, `MAIL_USERNAME`, `MAIL_PASSWORD`. Until then, emails (such as "verify your email address") are only written to the log.
8. **First company** *(done 23 Dec 2026, with the v1 core deploy)*: Delhi 6 with branches SR and Wanneroo, trading hours, holidays, leave types and shift templates. People and shifts are not seeded; managers add them. The seeder is safe to run again:

```
php artisan db:seed --class=Delhi6CompanySeeder --force
```

   Then the first Super admin login is linked to the company with the `company_admin` role (in `php artisan tinker`, inside `CurrentCompany::run($company, ...)` so the role is given in that company). Never run the plain `db:seed` in production: it adds demo logins with the password "password".

## Production `.env`

`~/apps/roaster/shared/.env` holds the real values; this is what differs from `.env.example`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://roaster.akshva.in
APP_KEY=...                  # generated on the server; never copied between environments

LOG_CHANNEL=daily
LOG_LEVEL=warning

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

MAIL_MAILER=log              # smtp once the mailbox exists (step 7)
MAIL_FROM_ADDRESS=no-reply@akshva.in

SENTRY_LARAVEL_DSN=          # PHP errors; empty turns it off
SENTRY_TRACES_SAMPLE_RATE=0.1
SENTRY_BROWSER_DSN=          # browser errors and web vitals; empty turns it off
SENTRY_BROWSER_TRACES_SAMPLE_RATE=0.1
```

Both DSNs come from sentry.io (one project for Laravel, one for React; the free plan is enough to start). They are read at runtime, so setting them needs `artisan optimize`, not a new deploy.

After editing it on the server, run `/opt/alt/php84/usr/bin/php artisan optimize` in `~/apps/roaster/current` so cached settings are refreshed.

## Each deploy

From the project folder, on a machine with the SSH alias above (Git Bash on Windows):

```bash
bash deploy/deploy.sh
```

It deploys the committed code (`HEAD` of the current branch); uncommitted changes and the local `.env` are never uploaded.

1. **Build** a clean copy of `HEAD` in a temporary folder: `composer install --no-dev --optimize-autoloader`, `npm ci`, `npm run build`. Hostinger never builds anything.
2. **Upload** it over SSH (`tar` stream) to `releases/<date>-<time>-<sha>`, leaving out `.env`, `storage/`, `node_modules/`, `tests/`, the prototype and docs.
3. **Activate** with `deploy/activate.sh` on the server:
   1. link `.env` and `storage` to `shared/`, and `public/storage` to the uploads folder;
   2. `php artisan migrate --force`, then `php artisan optimize`, while the old release still serves visitors;
   3. switch `current` to the new release in one step;
   4. on the first deploy, replace `public_html` with the link;
   5. `php artisan queue:restart`, so the next scheduled worker loads the new code;
   6. delete all but the newest 5 releases.
4. **Check** that `https://roaster.akshva.in/up` responds. If it doesn't within 30 seconds, `deploy/rollback.sh` points `current` back at the previous release.

The same steps can run on GitHub instead: add the step 5 secrets, then start the **deploy** workflow from the Actions tab (`.github/workflows/deploy.yml`, which uses `rsync`). It is manual-only, so merging to `main` doesn't deploy by itself.

Migrations must work with both the old and new code (see [CONTRIBUTING.md](CONTRIBUTING.md)), because they run before the switch. A failed migration stops the deploy before the switch, so the live site is untouched.

To roll back by hand, from the project folder: `ssh roaster-akshva "bash -s" < deploy/rollback.sh`.

## Backups

- Hostinger's own backups, plus a nightly `mysqldump` of the database copied off the server (e.g. with `spatie/laravel-backup` to Google Drive or S3-compatible storage), kept 30 days.
- Back up `shared/storage/app` (uploaded files) the same way.
- Test a restore on staging every quarter.

## Watching the plan's limits

hPanel shows CPU, memory, process and inode usage. Check it weekly, and after each new client goes live. When limits are hit at peak times, or queued notifications regularly wait more than 2 minutes, move to a VPS ([SCALABILITY.md](SCALABILITY.md), stage 2). The move needs only a copy of the database and uploads, a new `.env`, and a DNS change.
