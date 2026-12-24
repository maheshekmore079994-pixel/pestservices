# Runbook: deploying a release to the live site

Owner: whoever deploys (today: the product owner). Applies to admin.naturepestservices.com and to any staging copy. Pairs with `backup-restore.md` (run its section 1 before and section 3 after every deployment).

This release carries five migrations since the 2026-12-23 live build, a new scheduler entry that delivers messages, and three features that need environment values: outbound messaging (ADR 0011), the Android wrapper (ADR 0010) and the client portal (ADR 0012). Nothing in it destroys data; every migration adds columns or tables.

## 0. Before you start (10 minutes)

1. **HTTPS is required, not optional.** Browser install ("Add to Home screen"), the offline service worker, phone location sharing, copy-to-clipboard and the Android wrapper all refuse to work on plain `http://`. If the site still answers on `http://admin.naturepestservices.com`, put a certificate in front of it first (Let's Encrypt is free) and set `APP_URL=https://admin.naturepestservices.com`. Portal links and message texts are built from `APP_URL`, so a wrong value sends clients to the wrong address.
2. Take a backup (`backup-restore.md`, section 1) and confirm the archive opens.
3. Tell the office the site will be read-only for about five minutes. Technicians with the offline outbox keep working; their uploads sync afterwards.
4. Confirm the server has PHP 8.3+, Composer 2, MySQL 8 and, if you build on the server, Node 22. CI builds with exactly these (`.github/workflows/tests.yml`).

## 1. Build

Preferred: the git-based flow in `cpanel-deploy.md`, where GitHub Actions builds and the server runs `deploy.sh`. The manual paths below remain for hosts where that is not possible.

Build where Node is available, then ship the result. Either path produces the same `public/build` folder.

**On the server or a build box:**

```bash
git fetch && git checkout main && git pull --ff-only
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

**From this machine (shared hosting without Node):** run `npm.cmd run build` here, zip `public/build` together with the changed PHP, and upload. Keep `vendor/` in step with `composer.lock`; run `composer install --no-dev` on the host or upload the vendor folder built with the same PHP version.

## 2. Environment values

Open the live `.env` and check each line below. Values marked _new_ did not exist in the 2026-12-23 build.

| Key                                                                           | Set to                                               | Why                                                                                               |
| ----------------------------------------------------------------------------- | ---------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| `APP_ENV` / `APP_DEBUG`                                                       | `production` / `false`                               | Debug pages leak configuration.                                                                   |
| `APP_URL`                                                                     | `https://admin.naturepestservices.com`               | Portal links, message links, asset links.                                                         |
| `QUEUE_CONNECTION`                                                            | `database`                                           | Messages queue in MySQL; the scheduler drains them.                                               |
| `SESSION_DRIVER`, `CACHE_STORE`                                               | `database`                                           | Already in use; keep.                                                                             |
| `FILESYSTEM_DISK`                                                             | `local` (or your private disk)                       | Visit photos must not sit under `public/`.                                                        |
| `NATUREPEST_MESSAGING_DRIVER` _new_                                           | `log` until Twilio is ready, then `twilio`           | With `log`, nothing reaches a phone; the Messages page shows "Logged only".                       |
| `NATUREPEST_MESSAGING_COUNTRY_CODE` _new_                                     | `91`                                                 | 10-digit mobiles become `+91…`.                                                                   |
| `TWILIO_SID`, `TWILIO_TOKEN`, `TWILIO_SMS_FROM`, `TWILIO_WHATSAPP_FROM` _new_ | from the Twilio console                              | Only read when the driver is `twilio`. See `messaging.md` for DLT and WhatsApp template approval. |
| `NATUREPEST_ANDROID_PACKAGE` _new_                                            | `com.naturepestservices.field`                       | Must match the wrapper build.                                                                     |
| `NATUREPEST_ANDROID_FINGERPRINTS` _new_                                       | SHA-256 of the signing key, once it exists           | Empty is safe: the wrapper then shows a browser bar. See `android-app.md`.                        |
| `NATUREPEST_TRACKING_RETENTION_DAYS`                                          | `90` (default)                                       | Location pings older than this are deleted nightly.                                               |
| `NATUREPEST_ATTACHMENT_SCANNER`                                               | `heuristic` until ClamAV is installed, then `clamav` | Review item 8.4.                                                                                  |

After editing: `php artisan config:clear` so the new values are read before caching below.

## 3. Release steps (run in this order)

```bash
php artisan down --retry=60 --secret=naturepest-release
php artisan migrate --force
php artisan naturepest:verify-integrity
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
php artisan storage:link
php artisan up
```

- `migrate --force` applies, in order: `add_phone_to_users_table`, `create_tracking_tables`, `add_route_sequence_to_appointments`, `create_outbound_messages_table`, `add_portal_token_to_clients`. Each takes under a second on the current data size.
- `verify-integrity` must exit `0`. If it does not, stop, run `php artisan up`, and investigate before anyone writes data; the ledgers are protected by database triggers and a failed check means the schema is not what the code expects.
- While the site is down you can still open it at `/naturepest-release` to test as yourself.

## 4. Cron and queue (one line, once)

Add to the web user's crontab if it is not already there:

```cron
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

That single entry now does three jobs: delivers queued messages every minute (`queue:work --stop-when-empty`), prunes location pings at 03:30, and runs any future scheduled task. No Supervisor or long-running worker is needed at this team size. Check it is alive with `php artisan schedule:list` and, after a minute, `php artisan queue:monitor database`.

If the host offers only a web cron panel (cPanel), point it at the same command every minute.

## 5. People and data set-up after the first deploy of this release

These are one-time actions in the app, not on the server.

1. **Technician roles.** Users who go to site must have the Technician role so they get field mode, My day and duty tracking. Settings → Team.
2. **Mobile numbers.** Add a mobile number to every technician (phone sign-in) and every client (messages, WhatsApp share). Numbers without a country code are treated as Indian.
3. **Messaging settings.** Settings → Messaging: leave the master switch off until the Twilio driver is live, or turn it on with the `log` driver to see what would be sent on the Messages page.
4. **Portal links.** For each key client, Clients → row menu → Client portal link → Create, then Send on WhatsApp. New clients get a link automatically with their first completed report.
5. **Phone install.** Walk each technician through `install-on-phone.md`; the Android APK path is in `android-app.md`.

## 6. Smoke test (5 minutes, on a phone)

- Sign in with a mobile number as a technician; My day shows today's stops in planned order; "Open today's route in Maps" opens Google Maps.
- As the office: Schedule → Day plan suggests an order and saves it.
- Complete a visit end to end; Messages sent shows a `visit.completed` row (status `logged` or `sent`), and the link in it opens the sealed report without a login.
- Clients → a client row → Client portal link → Preview opens the portal page.
- `/.well-known/assetlinks.json` returns JSON (an empty list is fine until signing is set up).
- `php artisan naturepest:verify-integrity` exits `0` (already run in step 3; repeat after the smoke test if any data was written).

## 7. Rolling back

Code: check out the previous tag or re-upload the previous build, then `php artisan config:cache && php artisan route:cache && php artisan view:cache`. Do **not** run `migrate:rollback` on production: the new columns and tables are harmless to older code and dropping them would erase messages, routes and portal tokens already created. If a rollback must also remove data, restore the backup from step 0 by `backup-restore.md` section 2.

## 8. Still open after this release (review item 8.4)

- ClamAV staging rehearsal before switching `NATUREPEST_ATTACHMENT_SCANNER` to `clamav`.
- Offline outbox test on two real Android phones with poor signal.
- Package-to-base-unit conversions for products bought in packs.
- Twilio account, DLT registration and WhatsApp template approval (`messaging.md`), then flip the messaging driver.
- Android release keystore in GitHub secrets, then the fingerprint into `NATUREPEST_ANDROID_FINGERPRINTS` (`android-app.md`).
