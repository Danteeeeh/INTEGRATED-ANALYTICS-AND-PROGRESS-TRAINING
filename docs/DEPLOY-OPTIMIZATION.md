# Deploy & Optimization Runbook (2026-12-02)

Steps to ship the audit/cleanup/performance/security changes safely.
Order matters. Everything here is reversible; nothing deletes data.

## 0. Back up first

```bash
./scripts/backup-db.sh            # MariaDB dump -> storage/backups/db-*.sql.gz
tar -czf pre-deploy-files.tar.gz app config database resources routes public/vendor
```

A pre-change file backup also exists at
`../Qoder/2026-12-02/5dc576bc/backups/pre-change-2026-12-02.tar.gz`.

## 1. Composer (lock file is out of sync on purpose)

Dev deps `laravel/sail`, `laravel/pint`, `brianium/paratest` were removed from
`composer.json` (approved cleanup). Sync the lock, then install:

```bash
composer update laravel/sail laravel/pint brianium/paratest --no-install
composer install --no-dev --optimize-autoloader
```

## 2. Frontend build

CSS is now bundled (`resources/css/bundle.css`, `bundle-sms.css`) and Font
Awesome 6.5.1 is self-hosted under `public/vendor/fontawesome` (no CDN).

```bash
npm ci && npm run build
```

`public/build/manifest.json` must exist or every page 500s ("Vite manifest
not found"). Do not deploy without building.

## 3. Storage

- `php artisan storage:link` is still needed for **legacy** lesson materials
  stored on the `public` disk.
- **New** lesson materials go to the `local` (private) disk and are served
  through the authorized `files.serve` / `files.download` routes — no symlink
  involved. Existing public files keep working untouched.

## 4. Database migration (indexes)

```bash
php artisan migrate
```

`2026_12_02_000000_add_performance_indexes` adds:
`lesson_progress(student_id,status)`, `quiz_attempts(created_at)`,
`audit_logs(created_at)`, `enrollment_logs(created_at)`,
`aa_sync_logs(status,created_at)`; and drops two indexes that are exact
left-prefixes of existing unique keys (`quiz_attempts(quiz_id,student_id)`,
`exam_attempts(exam_id,student_id)`). Guarded with `hasIndex`, safe to re-run,
works on MySQL/MariaDB, SQLite and PostgreSQL.

## 5. Caches

```bash
php artisan cache:clear     # REQUIRED: permission cache + dashboard caches
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

`cache:clear` matters because role-permission lookups are now cached
(`role_permissions_{id}`, 10 min) and raw-DB migrations/seeders bypass the
model events that normally bust them. Dashboard caches (`admin_dashboard`,
`instructor_dashboard_{id}`, `student_dashboard_{id}`) self-invalidate on
model saves; clear once after deploy to be safe.

## 6. Queue worker — REQUIRED for login OTP and activation mail

`LmsPasswordReset`, `LoginOtpMail` and `NotificationEmail` are now queued
(`ShouldQueue`). With `QUEUE_CONNECTION=database` and **no worker running,
OTP emails never send and nobody can log in.** Either:

```bash
php artisan queue:work --sleep=3 --tries=3 --max-time=3600   # daemon (supervisor)
```

or, on shared hosting without daemons, a cron entry every minute:

```
* * * * * cd /path/to/app && php artisan queue:work --stop-when-empty >> /dev/null 2>&1
```

If neither is possible, set `QUEUE_CONNECTION=sync` in `.env` (mail sends
inline, slower requests, but nothing is lost).

## 7. Production .env checklist

| Key | Value | Why |
|---|---|---|
| `APP_ENV` | `production` | |
| `APP_DEBUG` | `false` | never expose stack traces |
| `APP_KEY` | set (`php artisan key:generate`) | |
| `SESSION_SECURE_COOKIE` | `true` | HTTPS only |
| `LMS_REGISTRATION_ENABLED` | `false` | accounts come from AA sync |
| `TRUSTED_PROXIES` | real proxy IP(s) | `*` trusts any X-Forwarded-* source |
| `SESSION_DRIVER` / `CACHE_STORE` | `database` | file fallbacks engage automatically if the tables are missing |
| `QUEUE_CONNECTION` | `database` (+ worker) or `sync` | see §6 |
| `LIVEKIT_URL/KEY/SECRET` | set | virtual classroom |

## 8. Behavior changes to verify after deploy

- **File access**: `files.download` / `files.serve` / file info now enforce
  `MediaFilePolicy` (admin, instructor, uploader, or enrolled student).
  Spot-check: student opens a lesson handout; outsider gets 403.
- **Quiz/exam start**: starting is a POST (`attempt.begin`); the GET attempt
  route only resumes. Buttons are forms now. Old bookmarks to the GET route
  land on the quiz/exam page with a "press Start" notice.
- **Question HTML**: sanitized on save and render (allowlist). Formatting
  (bold, lists, images, links) survives; scripts/handlers are stripped.
- **CSP**: enabled outside `local`. YouTube/Vimeo embeds, self-hosted assets
  and the configured LiveKit host are allowed. If a new external embed is
  added, extend `frame-src` in `SecurityHeaders`.
- **AA Staff login**: no blanket OTP exemption; only
  `lms.login_otp.exempt_emails` demo accounts skip the code.
- **Imported accounts**: random password + one-time set-password email
  (no shared `Password123!`).

## 9. Tests

```bash
composer install && php artisan test
```

The suite runs on in-memory SQLite (`phpunit.xml`: `QUEUE_CONNECTION=sync`,
`MAIL_MAILER=array`, OTP disabled). Tests touched by the behavior changes
above were updated in the same pass. **This suite was NOT executed in the
audit environment (no PHP/Composer installed — static verification only);
run it before shipping.**