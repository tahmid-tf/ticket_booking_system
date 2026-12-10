# Ticketbari operations runbook

How to run Ticketbari in production: server setup, deploys, background workers, backups, incidents and the launch checklist. Config files referenced here live in [`deploy/`](../deploy) and [`.env.production.example`](../.env.production.example).

---

## 1. Server

One Ubuntu 24.04 LTS VPS, provisioned and managed by **Laravel Forge** or **Ploi**.

| Item | Launch size | Notes |
|---|---|---|
| CPU / RAM | 4 vCPU / 8 GB | Scale up before big on-sales (see section 9). |
| Disk | 80 GB SSD | Media and private uploads stay on the server, with off-site backups. |
| PHP | 8.4 with `redis`, `pcntl`, `intl`, `gd`, `imagick`, `bcmath` | `pcntl` is required by Horizon. |
| MySQL | 8.0+ | Same server at launch; move to managed MySQL when traffic grows. |
| Redis | 7+ | Cache, sessions, queues, Horizon metrics. Bind to 127.0.0.1 with a password. |
| Node | 22+ | Only to build assets during deploys. |
| Region | Singapore or Mumbai | Lowest latency to Bangladesh with mainstream providers. |

Put the domain behind **Cloudflare** (DNS, TLS, caching of `/build/*` and `/storage/*`). Set Cloudflare SSL mode to "Full (strict)" and keep the origin certificate from Forge/Ploi (Let's Encrypt).

## 2. First deploy

1. Create the server and site in Forge/Ploi: PHP 8.4, MySQL database `ticket_booking`, Redis, web root `/public`, "zero-downtime deployments" on.
2. Connect the Git repository, branch `main`.
3. Paste [`deploy/forge-deploy.sh`](../deploy/forge-deploy.sh) as the deploy script.
4. Environment: copy `.env.production.example`, fill every value, then generate the key once with `php artisan key:generate --show` and paste it into `APP_KEY`. **Store `APP_KEY` in the password manager**; see section 7.
5. Add the Nginx additions from [`deploy/nginx/site.conf`](../deploy/nginx/site.conf) to the site's Nginx config.
6. Daemons (Forge "Daemons" / Ploi "Daemons"): add the commands from [`deploy/supervisor/horizon.conf`](../deploy/supervisor/horizon.conf) and [`deploy/supervisor/reverb.conf`](../deploy/supervisor/reverb.conf).
7. Turn on the site's scheduler (equivalent to [`deploy/scheduler.cron`](../deploy/scheduler.cron)).
8. Deploy. Then seed reference data once: `php artisan db:seed --force`. This creates roles, cities, categories, plans, fee rules, VAT and **unpublished** legal pages. It never creates demo users or events outside local.
9. Create the first platform admin: `php artisan tinker`, create the user, `->assignRole('super_admin')`. Sign in, set up two-factor authentication (required for `/admin`).
10. Run the checks in section 11 before opening sales.

## 3. Environment variables

Everything is listed with comments in `.env.production.example`. The ones that break things if wrong:

| Variable | Why it matters |
|---|---|
| `APP_KEY` | Encrypts sessions, event signing keys, organizer tax numbers, payout details and gateway payloads. Losing it makes that data unreadable and every ticket QR unverifiable. |
| `APP_DEBUG=false` | `true` exposes stack traces and config. |
| `PAYMENTS_SANDBOX=false` | The fake checkout must never be reachable in production. |
| `SESSION_SECURE_COOKIE=true` | Cookies only over HTTPS. |
| `BROADCAST_CONNECTION=reverb`, `REVERB_*` | Live seat maps and check-in dashboard. Pages fall back to polling if Reverb is down. |
| `VITE_*` | Baked into the JavaScript at build time: change them, then redeploy. |
| `ASSET_URL` | Optional CDN origin for `/build`. Leave empty to serve assets from the app (Cloudflare still caches them). |

After changing `.env`: `php artisan optimize` (the deploy script does this), and `php artisan horizon:terminate` so workers pick it up.

## 4. Background work

### Queues and Horizon

All queues run on Redis under **Horizon**, supervised by Supervisor/the Forge daemon.

| Queue | Jobs | Priority |
|---|---|---|
| `payments` | `ConfirmPayment` (server-to-server verification after a gateway callback) | Highest |
| `notifications` | `DeliverTickets` (email, SMS, PDF), `SendAttendeeMessage` | Middle |
| `default` | Broadcasts, event-cancellation refunds, everything else | Lowest |

- Dashboard: `https://[your-domain]/horizon`, platform `super_admin` and `admin` only.
- Set `HORIZON_NOTIFY_EMAIL` to get "long wait" alerts when a queue backs up (threshold in `config/horizon.php`, `waits`).
- Failed jobs: retry from Horizon, or `php artisan queue:retry all`.
- Every deploy runs `php artisan horizon:terminate`; the daemon restarts Horizon with new code. Jobs in progress finish first (`stopwaitsecs=120`).
- Local development on Windows has no `pcntl`, so it keeps `QUEUE_CONNECTION=database` with `php artisan queue:work`.

### Reverb (websockets)

- Runs as a daemon on `127.0.0.1:8080`; Nginx proxies `wss://[your-domain]/app` to it.
- Channels: public `event.{ulid}.seats` (seat changed, no personal data) and private `organizer.event.{ulid}` (check-ins; authorized for that organization's team in `routes/channels.php`).
- Every deploy runs `php artisan reverb:restart`.
- If Reverb is down, the seat map polls every 5 seconds and the check-in dashboard on its normal interval, so nothing breaks; it is just less instant.

### Scheduler

Runs every minute (`schedule:run`). What it does (`routes/console.php`):

| Command | Frequency | Purpose |
|---|---|---|
| `holds:release` | every minute | Frees seats and tickets from abandoned checkouts. |
| `payments:reconcile` | every 5 minutes | Confirms payments whose buyer never returned from the gateway. |
| `events:mark-ended` | every 15 minutes | Hides past events. |
| `settlements:create` | hourly | Creates settlements after each event's payout delay. |
| `billing:renew-subscriptions` | hourly | Renews organizer plans and issues invoices. |
| `waiting-rooms:prune` | daily | Deletes old queue entries. |
| `horizon:snapshot` | every 5 minutes | Horizon metrics (only when queues are on Redis). |

Check it is alive: `php artisan schedule:list`, and the Horizon "Recent jobs" list should show broadcasts and deliveries.

## 5. Monitoring

- **Uptime and status page:** Better Stack or UptimeRobot checking `https://[your-domain]/up` every minute. `/up` returns 500 when MySQL, Redis (cache) or the queue connection fails. Publish their hosted status page at `status.[your-domain]`.
- **Errors:** Sentry, server (`SENTRY_LARAVEL_DSN`) and browser (`VITE_SENTRY_DSN`). Phone numbers, emails, OTP codes, ticket codes and request secrets are stripped before sending (`App\Support\Monitoring\SentryScrubber`, `resources/js/lib/monitoring.ts`). Alert rules: any new issue, and more than 20 events per minute.
- **Queues:** Horizon long-wait email, and the Horizon dashboard during on-sales.
- **Logs:** `storage/logs/laravel-*.log` (daily, `LOG_LEVEL=warning`), `horizon.log`, `reverb.log`.

## 6. Backups and restore

### What is backed up

| Data | How | Where |
|---|---|---|
| MySQL | [`deploy/backup-db.sh`](../deploy/backup-db.sh) nightly at 02:30: `mysqldump --single-transaction`, gzip, encrypted with `age` | Off-site rclone remote, 30-day retention |
| `storage/app/private` (KYC documents, invoices) | Same script, tar + `age` | Same |
| Public media (`storage/app/public`) | Same script can include it; or rely on the server snapshot | Same |
| Whole server | Weekly provider snapshot | Hosting provider |

Simpler alternative: Forge/Ploi built-in database backups to S3-compatible storage. If you use them, still back up `storage/app/private` separately.

Setup: install `age` and `rclone`, run `rclone config` as the `forge` user to create the remote, generate a key pair on a **separate, offline machine** (`age-keygen -o backup.key`), and put only the public key (`age1…`) in `AGE_RECIPIENT`. Keep `backup.key` in the password manager and on offline media. **Without it, backups cannot be restored.**

### Restore (practice this monthly)

```bash
rclone copy offsite:[bucket]/ticket-booking/2026/12/db-<stamp>.sql.gz.age .
age -d -i backup.key db-<stamp>.sql.gz.age | gunzip | mysql -u <user> -p ticket_booking_restore
age -d -i backup.key private-<stamp>.tar.gz.age | tar -xz -C /path/to/storage/app
```

Restore into a scratch database first, run `php artisan migrate:status` against it, and spot-check a recent order. The restored site needs the **same `APP_KEY`** to read encrypted columns and verify tickets.

## 7. Keys and secrets

- **Encrypted at rest with `APP_KEY`:** `events.ticket_secret` (ticket QR signing), `organizations.trade_licence/tin/bin`, `payout_accounts.details`, `payments.payload`, `payment_webhooks.payload`, `refunds.payload`.
- **Not encrypted (queried for buyer limits, ticket lookup and OTP):** buyer phone numbers and emails. They are protected by database access control and encrypted backups.
- **Rotating `APP_KEY`** (on suspected leak or staff change):
  1. Put the current key in `APP_PREVIOUS_KEYS` and set a new `APP_KEY`.
  2. `php artisan optimize && php artisan horizon:terminate && php artisan reverb:restart`.
  3. Laravel decrypts with old keys and encrypts new writes with the new one. Encrypted columns are re-encrypted only when rows are saved again; keep the old key in `APP_PREVIOUS_KEYS` until a re-encryption pass (a tinker loop that touches and saves each affected row) has run.
  4. Everyone is signed out (sessions are encrypted). Ticket QR codes keep working, because the signing keys are decrypted, not changed.
- Gateway keys, SMS and Brevo keys: rotate in the provider dashboard, update `.env`, run `php artisan optimize`.
- Never paste secrets into Sentry, tickets or chat. Use the password manager.

## 8. Incident playbooks

### Payments failing or stuck

1. Horizon: is the `payments` queue moving? Restart with `php artisan horizon:terminate` if workers are stuck.
2. Sentry: errors from `BkashGateway` / `EpsGateway` / `StripeGateway`? Check the provider status page and your merchant dashboard.
3. `payments:reconcile` (every 5 minutes) confirms payments whose buyers did not return. Run it now with `php artisan payments:reconcile`.
4. If one gateway is down, buyers see its error and can go back and choose another method. There is no switch yet to hide a single gateway at checkout, so post a notice (Admin › Banners) pointing buyers to the working methods.
5. Buyer charged but no ticket: find the order in **Admin › Orders**, check **Payments** and **Payment webhooks**, then re-run confirmation from Horizon or refund.

### SMS provider down

Tickets still go out by email; SMS failures are logged in **Admin › SMS logs**. Switch `SMS_DRIVER`/`SMS_API_URL` to the backup provider, run `php artisan optimize`, and resend from the order page.

### Email bouncing or delayed

Check Brevo's dashboard and **Admin › Email logs**. Bounces arrive via the Brevo webhook (`/webhooks/brevo`). Buyers can always open tickets from the SMS link or "Find my tickets".

### Scanner sync problems at the gate

Scanners work offline: they verify tickets from the downloaded manifest and sync later, and the server resolves conflicts (the first valid scan wins).
1. Ask the gate lead to keep scanning. Offline is fine.
2. On the organizer's check-in dashboard, compare "checked in" with gate reports.
3. If a device's token was revoked or the event changed, re-register the device at `/scan`.
4. Duplicate scans after sync appear as "already used" with time and gate. That is expected behaviour, not data loss.

### Oversell alarm (more tickets than capacity)

Holds use row locks, so this should not happen. If it does:
1. Pause sales: edit the event in Admin (set sales end to now).
2. Compare `ticket_types.quantity_sold` with valid tickets in **Admin › Orders**.
3. Refund the latest orders over capacity (full refund, fees included) with a reason, and notify buyers.
4. Capture the timeline in Sentry and the logs before anything is changed.

### High-demand on-sale

A day before: turn on the **waiting room** and Turnstile for the event, scale the server up, set Horizon `maxProcesses` higher, warn the payment providers. During the sale, watch Horizon, Sentry and `/up`.

## 9. Scaling notes

- First bottleneck is usually PHP-FPM workers: raise `pm.max_children` with RAM.
- Move MySQL to a managed instance before Redis.
- Reverb handles thousands of connections on one process; raise `minfds` and the server's `ulimit -n` for more.
- The load test script is in `tests/load/checkout.js` (k6). Run it against staging, never production.

## 10. Content and compliance

- **Legal pages** (Terms, Privacy, Refund policy, Organizer agreement) are seeded as **unpublished drafts** with `[placeholders]`, in English and Bangla. A Bangladeshi lawyer must review them; then fill the placeholders and publish them in **Admin › Pages**. They appear in the site footer once published.
- **Analytics:** optional, cookie-free Plausible or Umami via `ANALYTICS_SCRIPT_URL` and `ANALYTICS_DOMAIN`. No consent banner is needed because no cookies are set.
- **VAT:** 15% on platform fees and add-ons (Admin › Tax rules). Confirm rates and invoice format with your accountant.

## 11. Launch checklist

- [ ] All `.env` values filled; `APP_DEBUG=false`; `PAYMENTS_SANDBOX=false`.
- [ ] `APP_KEY` and the backup private key stored in the password manager.
- [ ] Live bKash, EPS and Stripe credentials; one small real purchase and refund per gateway.
- [ ] bKash: the live site domain registered with bKash as the merchant callback URL (otherwise every payment is refused with "Invalid Merchant Callback URL (2049)"); `php artisan bkash:check` passes on the server.
- [ ] Gateway webhooks pointed at `https://[your-domain]/webhooks/payments/{gateway}`; Brevo webhook at `/webhooks/brevo`.
- [ ] Turnstile site and secret keys set; checkout shows the widget.
- [ ] SMS sender ID approved by the provider; test SMS received.
- [ ] SMS gateway credentials set, so the fixed `SMS_TEST_CODE` is no longer used (it is never used in production).
- [ ] Email domain authenticated in Brevo (SPF, DKIM, DMARC).
- [ ] DNS and TLS through Cloudflare (Full strict); `https://` redirects work; HSTS header present.
- [ ] Horizon, Reverb and the scheduler running (Forge/Ploi daemons green; `/horizon` shows workers).
- [ ] Live seat map updates between two browsers; check-in dashboard updates on a scan.
- [ ] `/up` monitored; status page published; Sentry receiving a test error (`php artisan sentry:test`).
- [ ] Nightly backup ran and a restore drill succeeded.
- [ ] Legal pages reviewed, placeholders filled and published.
- [ ] Bangla copy reviewed by a native speaker (`tests/Feature/TranslationCoverageTest.php` keeps every public string translated).
- [ ] Lighthouse mobile ≥ 90 (performance and accessibility) on home, event and checkout pages; an axe scan has no serious issues.
- [ ] Scanner tested on the actual gate phones and handheld scanners, online and in airplane mode.
- [ ] First platform admin has two-factor authentication on.
