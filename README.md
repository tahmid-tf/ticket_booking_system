# Ticketbari — Event ticketing for Bangladesh

A self-serve ticketing platform built for the Bangladeshi market. Organizers sign up, publish an event and start selling in minutes; buyers pay with bKash, EPS (Nagad, Rocket, bank cards) or international cards and receive tickets that work offline; gate staff scan tickets with a phone or a handheld scanner, even without signal.

> The name, colours, support details and legal entity all come from `config/brand.php`, set through `BRAND_*` variables in `.env`, so a rebrand needs no code changes.

**What sets it apart**

- **Simple, all-in pricing** — a flat ৳50 service charge per ticket and a 2.5% gateway fee, shown to buyers as a clear "Buyer pays" breakdown. Platform admins can set different fees for each organization.
- **Self-serve onboarding** — organization and verification documents in one form; staff approve the organization from the admin panel.
- **Tickets that always work** — printable QR tickets with a readable ticket number, delivered by email (with PDF), SMS and Apple/Google Wallet, and cached for offline use.
- **Check-in for every team** — organizers, managers and shared scanner accounts check people in by camera or by typing the ticket number, with a full check-in history.
- **Team control** — owners create manager and scanner accounts, choose exactly what each manager may change, and approve ticket deletions.
- **Fair access** — virtual waiting room, bot protection, per-buyer limits and ID-checked tickets.
- **Bangla-first** — every public screen in English and বাংলা, with BDT formatting (৳1,25,000) and Dhaka time.

---

## Contents

- [Tech stack](#tech-stack)
- [Requirements](#requirements)
- [Local setup](#local-setup)
- [Demo accounts](#demo-accounts)
- [Everyday commands](#everyday-commands)
- [Configuration](#configuration)
- [How the platform works](#how-the-platform-works)
- [Build history: every phase](#build-history-every-phase)
- [Project structure](#project-structure)
- [Testing](#testing)
- [Deployment](#deployment)
- [Further documentation](#further-documentation)

---

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.4, Laravel 13, MySQL 8 |
| Frontend | Inertia.js v3, React 19, TypeScript, Tailwind CSS 4, shadcn/ui conventions, Vite |
| Admin panel | Filament 5 at `/admin` |
| Auth | Laravel Fortify (email or phone login, SMS one-time codes, TOTP two-factor), Sanctum tokens for scanner devices |
| Permissions & audit | spatie/laravel-permission, spatie/laravel-activitylog |
| Media | spatie/laravel-medialibrary (WebP/AVIF conversions, private KYC disk) |
| Tickets | endroid/qr-code, picqer/php-barcode-generator, barryvdh/laravel-dompdf |
| Payments | bKash Tokenized Checkout, EPS, Stripe Checkout — all over Laravel's HTTP client |
| Messaging | Brevo (SMTP + webhooks), configurable HTTP driver for Bangladeshi bulk-SMS gateways |
| Real time & queues | Laravel Reverb (WebSockets), Horizon on Redis in production |
| Monitoring | Sentry (server and browser), extended `/up` health check |
| Scanner | Installable PWA with IndexedDB, `@zxing/browser` camera scanning, keyboard-wedge handheld support |

---

## Requirements

- PHP **8.4** with `bcmath`, `intl`, `pdo_mysql`, `zip`, `gd`, `exif` and `openssl`
- Composer 2
- Node.js **24** and npm
- MySQL **8.0**
- Redis (production only — local development uses the database queue and cache)

On Windows, [Laragon](https://laragon.org) provides PHP, MySQL and Composer in one install. Horizon needs `pcntl`, which Windows does not have; the project's Composer platform config lets it install anyway, and local development does not use it.

---

## Local setup

```bash
# 1. Install dependencies
composer install
npm install

# 2. Environment
cp .env.example .env
php artisan key:generate
```

Create two MySQL databases — one for the app, one for the test suite:

```sql
CREATE DATABASE ticket_booking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE ticket_booking_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Set `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` in `.env`, then:

```bash
# 3. Schema and demo data (cities, categories, plans, a demo organizer with 10 events)
php artisan migrate --seed

# 4. Public storage link for event images
php artisan storage:link

# 5. Run everything: web server, queue worker, log tail and Vite
composer dev
```

Open <http://localhost:8000>.

In a second terminal, run the scheduler. It releases expired ticket holds every minute, reconciles payments and ends finished events:

```bash
php artisan schedule:work
```

Optional — live seat maps and check-in counters over WebSockets (pages fall back to polling without it):

```bash
php artisan reverb:start
```

Then set `BROADCAST_CONNECTION=reverb` in `.env`. Leave it as `log` when Reverb is not running.

---

## Demo accounts

Created by the seeder in the `local` environment only. Every demo password is `password`.

| Account | Sign in with | What you can do |
|---|---|---|
| Platform super admin | `admin@example.com` | Everything in the admin panel at `/admin`. Two-factor authentication is required by default; set it up, or switch the requirement off, under Settings › Security. |
| Demo organizer | `organizer@example.com` or `01700000001` | Organizer dashboard at `/organizer` for *Nightjar Live* (owner), with 10 events and a seated venue. Create manager and scanner accounts under *Staff accounts*. |
| Buyer | Any new account, or checkout as a guest | Browse, buy, view tickets at `/tickets`. |

**One-time SMS codes without an SMS provider:** while no SMS gateway credentials are set, every code is `000000` (set by `SMS_TEST_CODE`). Each message is also recorded in the admin panel under *SMS logs*. This never applies in production.

**Payments without gateway credentials:** each gateway defaults to the built-in sandbox, which shows a test page where you choose to pay or cancel. No money moves.

---

## Everyday commands

| Command | Purpose |
|---|---|
| `composer dev` | Web server, queue listener, log tail and Vite together |
| `php artisan schedule:work` | Run scheduled jobs locally |
| `php artisan test --compact` | Full test suite |
| `vendor/bin/pint --dirty` | Format changed PHP files |
| `npm run typecheck` | TypeScript check |
| `npm run build` | Production frontend build |
| `php artisan migrate:fresh --seed` | Rebuild the local database with demo data |
| `php artisan bkash:check` | Confirm the bKash credentials work (requests a token only, no payment) |

**Scheduled jobs** (`routes/console.php`):

| Job | Schedule | What it does |
|---|---|---|
| `holds:release` | every minute | Frees tickets and seats from checkouts that ran out of time |
| `payments:reconcile` | every 5 minutes | Re-checks unfinished payments for buyers who never returned from the gateway |
| `events:mark-ended` | every 15 minutes | Marks finished events as ended |
| `billing:renew-subscriptions` | hourly | Renews organizer plans and handles the grace period |
| `waiting-rooms:prune` | daily | Removes old waiting room entries |
| `horizon:snapshot` | every 5 minutes | Horizon metrics (only when the queue runs on Redis) |

---

## Configuration

Everything is configured through `.env`. `.env.example` lists every variable for local work; `.env.production.example` is the production template.

| Area | Variables | Notes |
|---|---|---|
| Brand | `BRAND_*` | Name, tagline, colour, support contacts, legal entity, trade licence, BIN |
| Payments | `PAYMENTS_SANDBOX`, `PAYMENTS_{BKASH,EPS,STRIPE}_DRIVER` | Driver `sandbox` uses the built-in test gateway; `bkash`, `eps` or `stripe` uses the real API. The sandbox is always off in production. |
| bKash | `BKASH_BASE_URL`, `BKASH_APP_KEY`, `BKASH_APP_SECRET`, `BKASH_USERNAME`, `BKASH_PASSWORD` | Live URL: `https://tokenized.pay.bka.sh/v1.2.0-beta`. Your site's domain must be registered with bKash as the callback URL. |
| EPS | `EPS_*` | Merchant ID, store ID, username, password, hash key |
| Stripe | `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` | Webhook endpoint: `/webhooks/payments/stripe` |
| Email | `MAIL_*`, `BREVO_API_KEY`, `BREVO_WEBHOOK_SECRET` | Brevo SMTP; bounces arrive at `/webhooks/brevo` |
| SMS | `SMS_DRIVER`, `SMS_API_URL`, `SMS_API_KEY`, `SMS_SENDER_ID`, `SMS_PARAM_*`, `SMS_TEST_CODE` | `log` driver locally; `http` driver adapts to most Bangladeshi bulk-SMS gateways |
| Wallet passes | `APPLE_WALLET_*`, `GOOGLE_WALLET_*` | Wallet buttons stay hidden until these are set |
| Bot protection | `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` | Cloudflare Turnstile; off when empty |
| Real time | `BROADCAST_CONNECTION`, `REVERB_*`, `VITE_REVERB_*` | |
| Monitoring | `SENTRY_LARAVEL_DSN`, `VITE_SENTRY_DSN`, `HORIZON_NOTIFY_EMAIL` | Off when empty |
| Analytics | `ANALYTICS_SCRIPT_URL`, `ANALYTICS_DOMAIN` | Cookie-free analytics (Plausible or Umami); off when empty |
| Fees | `DEFAULT_SERVICE_CHARGE`, `DEFAULT_GATEWAY_FEE_BPS` | Platform defaults in paisa and basis points: `5000` (৳50 per ticket) and `250` (2.5%). Admins can override both per organization. |

### Feature switches

Some finished parts of the product are switched off until they are ready to launch (`config/features.php`). A switched-off feature is hidden from menus and its pages and actions return *not found*. All default to `false`, except payouts.

| Variable | Turns on |
|---|---|
| `FEATURE_REFUNDS` | Organizer refunds (the Refund button on an order and the *Refunds* manager permission) |
| `FEATURE_ADMIN_MONEY` | *Refunds to send* in the admin panel |
| `FEATURE_ADMIN_EVENT_CANCEL` | *Cancel event* in the admin event review, without a request from the organizer; refunds every buyer in full (also needs `FEATURE_REFUNDS`) |
| `FEATURE_ORGANIZER_PAYOUTS` | Payouts and event cancellation requests: the organizer Payouts page and the admin review page (on by default) |
| `FEATURE_ORGANIZER_BILLING` | The organizer Billing page and plans |
| `FEATURE_PUBLIC_PRICING` | The public pricing page and fee calculator |
| `FEATURE_GATES` | Entry gates on the check-in pages |
| `FEATURE_DEVICE_SCANNER` | The older offline scanner app for registered phones at `/scan` |
| `FEATURE_TICKET_TRANSFERS` | Ticket holders passing a ticket on from *My tickets* |

---

## How the platform works

### Three kinds of user

| | Where | Who |
|---|---|---|
| **Buyers** | Public site, `/tickets` | Anyone — guest checkout is allowed |
| **Organizers** | `/organizer` | Event companies. Team roles: owner, manager, finance, scanner |
| **Platform staff** | `/admin` | Roles: super admin, admin, finance, support. Two-factor authentication is required unless a super admin switches it off. |

### Organizer journey

1. **Start selling** (`/organizer/register`): one form takes the contact details and verification documents (trade licence, NID, TIN), then an SMS code confirms the number. The password is optional: sign-in also works by SMS code, and one can be added later under Settings → Security.
2. **Dashboard:** opens straight away while staff review the documents on the admin *Organizations* page. People who already have an account fill in the same form at `/organizer/onboarding`.
3. **Event wizard** (four steps, autosaved): basics → when and where (write the address, pick a saved place or paste a Google Maps link) → seats and prices (VIP, normal and any other type) → review and publish. Verified organizers publish straight away; others go to admin review.
4. **Sell:** buyers check out; tickets go out by email, SMS and wallet pass. Organizers can also add **custom entries** — free tickets for guests and sponsors, issued in batches with a remark and who added them, kept out of the sales figures.
5. **Event day:** staff check people in at `/organizer/check-in` by camera or ticket number; check-ins stop once the event ends, and every scan is kept in *Check-in history* with who scanned it.
6. **Get paid:** once the event has ended, the owner or finance member requests its payout on the *Payouts* page. In the admin panel, *Payouts* shows the request with the full calculation and checks. The admin sends the money and records it with the transaction copy (PDF or photo), or rejects the request with remarks; the organizer is told by email either way. Events that ended without a request are listed too, and can be paid directly.
7. **Cancel an event:** the owner asks from the event's menu, with a reason and a payout account. Sales stop at once and the request appears under *Payouts › Cancelled* in the admin panel with the same calculation. Confirming it records the ticket money sent to the organizer, cancels the event and emails every buyer; the organizer then refunds the ticket prices, and the platform keeps its fees. Rejecting it puts the event back on sale.

### Organizer team

| Role | What they can do |
|---|---|
| **Owner** | Everything, including *Staff accounts*, *Manager access*, the audit log, payouts and billing |
| **Manager** | Sees events, orders, attendees and check-ins, adds custom entries and asks for tickets to be deleted. The owner ticks what else each manager may change on *Manager access*: events, promo codes, delete and restore tickets, attendee messages, check-in, gates, scanner assignments, organizer details (and refunds, when switched on). Never money pages or staff accounts. |
| **Finance** | Sales, orders and attendees, plus payouts and billing |
| **Scanner** | Shared check-in logins created by the owner, limited to the events they are assigned to on *Scanner assignments*; they land on a gate dashboard after sign-in |

**Ticket deletion:** owners (and managers allowed to) delete a ticket straight away; it stops working at the gate and its place goes back on sale. Other managers send a deletion request with a reason, which owners approve or decline on *Deletion requests*. Deleted tickets can be restored from *Deleted tickets*.

### Platform administration

The Filament panel at `/admin` is kept lean and matches the organizer panel's look, in English and বাংলা:

- **Organizations** — approve or reject verification documents, set an organization's own service charge and gateway fee, and open the organization in **admin mode**: the normal organizer panel with full powers, under a banner, so admins work exactly as the organizer would.
- **Event review** — approve or reject submitted events, feature them, view them on the site.
- **Audit log** — one shared trail of every change by organizers and admins, with a *Made by* column showing whether the platform or the organization's own team did it. Organization owners see their own part at `/organizer/audit-log`.
- **Venues, Cities, Categories, Pages, Banners** and **Staff** accounts with roles.
- **Settings › Security** — each staff member manages their own Google Authenticator; super admins decide whether two-factor is required for all staff.

### Buyer journey

Search or browse → event page with all-in prices → pick tickets or seats (held for 10 minutes) → details and phone code where required → pay with bKash, EPS or card → tickets by email, SMS and in *My tickets*, available offline.

### Money

All amounts are stored as integer **paisa** (`BIGINT`). Each ticket carries a flat service charge (৳50 by default) and the order a gateway fee (2.5% by default); both come from the organization's own fees when an admin has set them. Buyers see the breakdown before paying: seat price + gateway fee + service charge, rounded to whole taka. The breakdown is frozen onto each order, so later fee changes never alter past orders. Every sale, fee, refund and payout is written to an append-only ledger.

---

## Build history: every phase

The platform was built in phases. Each phase is one commit on `main`; the full plan is in [`docs/BUILD_PLAN.md`](docs/BUILD_PLAN.md).

### Phase 0 — Foundations · `9700f1f`
Laravel 13 with Inertia v3, React 19, TypeScript and Tailwind 4; Filament admin restricted to staff roles; permissions, activity log, laravel-data and Sanctum; `config/brand.php` as the single source of brand identity; English/Bangla switching; a money helper (paisa, lakh grouping, Bangla digits) in PHP and TypeScript; MySQL for app and tests; GitHub Actions CI; `docs/PRODUCT.md`.

### Phase 1 — Design system and key screens · `9d6ac85`
UI component library (inputs, cards, dialogs and sheets, tabs, stepper, countdown, empty states, stat cards), public and organizer layouts with a mobile bottom nav and dark mode, and every key screen with mock data: home, browse, event page, seat picker, checkout, order success, My tickets, pricing calculator, organizer dashboard and a styleguide. Full Bangla translations.

### Phase 2 — Database schema and models · `fabebb5`
39 tables, 21 enums and 41 models. Money as `BIGINT` paisa, public ULIDs for URLs, soft deletes on business tables. Constraints that prevent duplicate payments, duplicate ticket codes and two live tickets for one seat; full-text search on events. Seeders for Bangladeshi cities and categories, plans with attendee tiers, add-ons, gateway fees, 15% VAT and a demo organizer with 10 events and a 148-seat venue.

### Phase 3 — Auth, roles and organizer onboarding · `55907ee`
Email-or-phone login with SMS one-time codes and phone verification, TOTP two-factor (required for the admin panel), the four-step organizer onboarding with private KYC uploads and an encrypted payout account, team invites by email or SMS, and the admin KYC review queue.

### Phase 4 — Fee calculator, pricing and subscriptions · `dc1a6c2`
The `FeeCalculator` with volume tiers, fixed fees, per-ticket caps, blended gateway fees, VAT, add-ons, both fee modes and a cheapest-plan comparison; the public pricing page; organizer billing with prorated upgrades, scheduled downgrades, renewals with a grace period and PDF VAT invoices; admin pages for plans, add-ons, gateway fees and tax rules.

### Phase 5 — Event wizard, seat maps and event lifecycle · `2b1a111`
The five-step autosaving event wizard (rich-text description, cover cropping, venue search with a map pin, multi-day sessions, ticket types, promo codes, checkout questions, live fee panel); an SVG seat map designer with sections, price zones and accessible/held seats, versioned when a live event uses it; the draft → review → published → ended/cancelled lifecycle, duplication and the admin event review queue.

### Phase 6 — Discovery, search and SEO · `a6b9939`
A home feed from real data (featured, this weekend, near you, trending, categories), full-text search with city, category, price, free, online and date filters and infinite scroll, event pages priced from the publish-time fee snapshot, server-rendered meta and Open Graph tags, schema.org JSON-LD, `sitemap.xml`, organizer profiles with follow, catalog caching and responsive WebP/AVIF images.

### Phase 7 — Holds, checkout and payments · `9be3701`
Row-locked inventory holds (10 minutes, extended while paying) with scheduled release; guest-friendly checkout with attendee names, questions, promo codes and phone codes for high-demand events; the real seat picker; bKash, EPS and Stripe drivers with server-side verification, amount checks, idempotency keys and deduplicated webhooks; automatic recovery for late payments, payment reconciliation, full and partial refunds, cancellation refunds and ledger entries for every money movement.

### Phase 8 — Tickets and delivery · `1be14cd`
Printable PDF tickets (QR + Code128), ticket emails with the PDF attached and SMS with a short link, sent by retrying queued jobs with delivery logs; the configurable HTTP SMS driver; My tickets with lookup by phone code, resend and official transfer; Apple Wallet and Google Wallet passes; a service worker that keeps tickets available offline.

### Phase 9 — Offline gate scanner and live check-in · `f097c0a`
The scanner app at `/scan`: register a device, pick event and gate, download the ticket list and scan without signal by camera, handheld scanner or manual entry, with full-screen green/red/amber results, sound and vibration. Device tokens, delta sync and a server referee where the earliest valid scan wins. Organizer check-in dashboard with gates, device management and a live entry-rate chart.

### Phase 10 — Organizer back office and payouts · `a419b21`
Sales dashboard and charts, orders with full fee breakdowns and refunds, attendee list with CSV export and email/SMS messaging (with a cost preview), promo code reports, and the payout centre: balances, per-event settlements, payout requests, statements and VAT invoice PDFs. (Payouts were later changed to one reviewed request per finished event.)

### Phase 11 — Platform administration · `10301ad`
Staff accounts and roles, logged and restricted sign-in as an organizer, event moderation, finance workflows for settlements, payouts and refunds (each money action needs a reason and is audited), platform metrics, payment, webhook, email and SMS logs, an activity log viewer, editable site pages and home page announcements.

### Phase 12 — Fair access for high-demand sales · `701465d`
A virtual waiting room with randomised entry at sale start, Cloudflare Turnstile on queue entry and payment, per-phone rate limits and per-buyer ticket caps across orders, names on tickets with an ID check at the gate, organizer transfer rules, rotating QR codes verified offline, and a k6 load-test script (`tests/load/checkout.js`).

### Phase 13 — Hardening and launch · `e90b3ce`
Nonce-based Content Security Policy and security headers, an authorization test across every route, cross-organization access tests, strict models outside production, encryption of signing keys, tax numbers and gateway payloads at rest, Sentry with personal-data scrubbing, Horizon queues, Reverb broadcasts for seat maps and check-ins, an extended health check, deployment scripts, draft legal pages in English and Bangla, and the operations runbook.

### Since Phase 13

| Commit | Change |
|---|---|
| `e40b7d0` | Dark-mode dropdowns, scrollable chip rows that fade instead of clipping, mobile layout fixes |
| `dc6d515` | Browse filters now show their current state after changing |
| `d5678d6` | Fixed one-time code (`SMS_TEST_CODE`) while no SMS provider is configured |
| `af69c41` | bKash gateway hardening, `bkash:check` command, tests can never reach a real gateway |
| `1dd16bd` | Password confirmation fixed for email-or-phone logins |
| `3530108` | Platform staff see a note instead of organizer onboarding |
| `2eac75e` | Pricing calculator shows the working behind every line |
| `867e5b2` | Platform renamed to Ticketbari |
| `2381c29`, `775bc9a` | One-form organizer registration with SMS verification; payout setup moved out of onboarding |
| `785ce55` | EPS reconciliation keeps checking open payments and renews its token sooner |
| `01a9964`, `8db76fb` | Four-step event wizard with seat types and prices together; flat ৳50 service charge and 2.5% gateway fee with a clear buyer breakdown |
| `c7d3d89` | Google Maps links for event venues |
| `3167ff4`, `57e91bc` | Feature switches; readable event-prefixed ticket numbers; camera and typed-number check-in; Excel attendee export |
| `f71775d`, `be812e1` | Check-in history and attendee details on check-in; ticket transfers behind a switch |
| `bf478b5` | Organizer details encrypted with an older `APP_KEY` can still be read |
| `3f8892e`, `8045c06` | Mobile menus with language and theme controls; everyone lands on their own dashboard after sign-in |
| `a808a4e`, `ae583b5`, `d1e99c1` | Shared scanner accounts with event assignments and a gate dashboard; check-ins close when an event ends |
| `00ebc6f` | *My tickets* grouped by event with swipe and an enlarged code view |
| `37773dc` | Fixed, printable QR codes by default; fuller ticket PDFs |
| `365ee8a` | Custom entries; ticket deletion with restore |
| `7936664`, `9a00c6a` | Manager accounts, deletion requests for owner approval; staff accounts limited to owners |
| `1e31884` | Admin mode in the organizer panel, per-organization fees, shared audit log, per-manager access |
| `39c9157` | Admin panel restyled like the organizer panel and translated to Bangla; venue map previews; admin money pages behind a switch |
| `c107c38` | Settings › Security for staff two-factor; event review redesign; admin event cancellation behind a switch |
| `c73e995` | Calendar date picker for event browsing filters |
| *(uncommitted)* | Manager access as a list and editor; refunds and event cancellation behind `FEATURE_REFUNDS` |

---

## Project structure

```
app/
  Console/Commands/     Scheduled and maintenance commands
  Enums/                Statuses and types (orders, payments, tickets, roles…)
  Events/, Listeners/   Broadcast events and app listeners
  Filament/             Admin panel resources, pages, widgets and admin-header views
  Http/
    Controllers/        Public, checkout, organizer, scanner and webhook controllers
    Middleware/         Security headers, onboarding, admin mode, feature switches, two-factor
    Requests/           Form requests (validation and authorization)
  Jobs/                 Payment confirmation, ticket delivery, attendee messages
  Models/               Eloquent models
  Policies/             Authorization
  Support/
    Billing/            Fee engine, subscriptions
    Audit/              Shared audit trail for organizers and admins
    Checkout/           Inventory holds, buyer limits
    Discovery/          Catalog and search
    Payments/           Gateway drivers (bKash, EPS, Stripe, sandbox)
    Scanning/           Ticket verification and scan referee
    Sms/                SMS drivers
config/brand.php        Brand identity
config/features.php     Feature switches
config/fees.php         Default service charge and gateway fee
database/               Migrations, factories, seeders
deploy/                 Forge/Ploi deploy script, Supervisor, Nginx, backups
docs/                   Product brief, build plan, operations runbook
lang/bn.json            Bangla translations
resources/js/
  components/           Shared React components (ui/ holds the design system)
  layouts/              Public, organizer and settings layouts
  pages/                Inertia pages
  lib/, hooks/          Money, fees, realtime, monitoring helpers
routes/                 web, api (scanner), channels, console
tests/                  Feature and unit tests, k6 load test
```

---

## Testing

```bash
php artisan test --compact
```

The suite (about 700 tests) runs against the `ticket_booking_test` MySQL database. Payment gateways are pinned to the sandbox in `phpunit.xml`, and any outgoing HTTP request that a test has not faked fails, so tests can never reach a real gateway or provider whatever `.env` contains.

Coverage includes the fee engine, checkout and inventory races, every payment gateway (with faked replies), refunds and ledger balances, ticket signing and delivery, check-in and scanner sync, custom entries and ticket deletion, manager permissions, admin mode and the audit log, feature switches, admin permissions and two-factor settings, an authorization check across every route, security headers and Bangla translation coverage (public, organizer and admin screens).

Load test for checkout (needs [k6](https://k6.io)):

```bash
k6 run tests/load/checkout.js
```

Before committing: `vendor/bin/pint --dirty`, `php artisan test --compact`, `npm run typecheck` and `npm run build`.

---

## Deployment

The target is an Ubuntu server managed with Laravel Forge or Ploi: PHP-FPM, Nginx, MySQL, Redis, Horizon for queues, Reverb for WebSockets and Supervisor to keep them running. Everything needed is in `deploy/`:

| File | Purpose |
|---|---|
| `deploy/forge-deploy.sh` | Zero-downtime deploy steps (works for Ploi too) |
| `deploy/supervisor/horizon.conf`, `reverb.conf` | Keep queues and WebSockets running |
| `deploy/scheduler.cron` | Scheduler entry |
| `deploy/nginx/site.conf` | Caching, compression, WebSocket proxy, upload size |
| `deploy/backup-db.sh` | Nightly encrypted database and private-file backups |

Start from `.env.production.example`. Before taking real money, work through the launch checklist in [`docs/OPERATIONS.md`](docs/OPERATIONS.md): legal review of the draft legal pages, Bangla copy review, live gateway credentials with one small real purchase and refund per gateway, the bKash callback domain, SMS sender ID, Turnstile keys, DNS and TLS.

---

## Further documentation

- [`docs/PRODUCT.md`](docs/PRODUCT.md) — product brief, positioning, plans and fee formula
- [`docs/BUILD_PLAN.md`](docs/BUILD_PLAN.md) — competitor audit, standards and the phase-by-phase plan
- [`docs/OPERATIONS.md`](docs/OPERATIONS.md) — server setup, queues, backups, key rotation, incident playbooks and launch checklist
