# Ticketbari — Self-serve Event Ticketing for Bangladesh: Audit, Strategy & Phase-by-Phase Build Plan

## Context
You want a ticketing platform that beats Tickify and Quicket in Bangladesh. The repo at `C:\laragon\www\ticket-booking` is a **fresh Laravel 13 skeleton** (PHP ^8.3, Tailwind 4, Vite 8, 3 default migrations, nothing built yet). Decisions confirmed:
- **Frontend:** Inertia + React (TypeScript) + Tailwind 4 + shadcn/ui
- **Admin:** Filament 4
- **Scanner:** installable PWA first (camera + USB/Bluetooth handheld scanners, offline); native Flutter app later
- **DB:** MySQL 8 · **Payments:** bKash (Tokenized Checkout), EPS, Stripe · **Email:** Brevo (SMTP + API) · **SMS:** local provider behind a driver interface
- **Brand:** `Ticketbari` placeholder, driven by `config('app.name')` + a `config/brand.php` file

> Note: I have no saved notes on your past projects. Prompts assume solid Laravel skills; adjust depth as you like.

---

## 1. Competitor audit (summary)

| Area | Tickify (tickify.live) | Quicket (quicket.me) | Gap we exploit |
|---|---|---|---|
| Organizer onboarding | **Sales-led**: "Start selling" → contact button only; staff set up events | Self-serve, "go live in minutes", Studio app | Truly self-serve wizard, live in < 10 min |
| Public pricing | **None** published; buyer "platform fee" with no numbers | 0% on free events; paid = "Competitive", custom for 1000+ | **Full public pricing + live commission calculator** |
| Payouts | After event, terms in private agreement | Local-currency, schedule not published | Published schedule; early/rolling payouts for verified organizers |
| Payments | bKash, cards, gpay, Pathao Pay, upay | bKash, Nagad, Upay, Pathao Pay, cards (+Thai rails) | bKash + EPS (covers Nagad/Rocket/banks) + Stripe intl. cards |
| Ticket format | Email + account, QR only | Email, print/phone; QR/barcode not stated | **QR + Code128 barcode**, email + **SMS** + Apple/Google Wallet + PDF |
| Scanning | QR, single-use; app not described | Studio app, offline, role-scoped staff | Same + **USB/Bluetooth handheld laser** support (barcode) + multi-gate live dashboard |
| Refunds | Platform fee never refunded; refunds only to bKash | 5% refund charge; 3-day window | Fair policy: fees refunded when organizer cancels; refund to original method |
| Discovery/UX | No homepage search; stale "Happening now" (past dates); dead links | Many verticals dilute message; two organizer entry points | Search-first home, city + date filters, auto-expire past events, one clear organizer CTA |
| Trust | Inconsistent trade licence numbers; unsourced stats | Self-reported scale stats; inconsistent emails | Verified organizer badges, transparent fee receipts, consistent legal info |

## 2. Global standards to build to
- **All-in pricing:** show the total buyer price (incl. fees) from the first screen — the direction set by the US FTC live-event "junk fee" rule (2025) and EU consumer law. Our brand promise.
- **Accessibility:** WCAG 2.2 AA (contrast, keyboard, focus, screen-reader seat map alternative).
- **Performance:** Core Web Vitals — LCP < 2.5s, INP < 200ms, CLS < 0.1 on a mid-range Android over 4G.
- **Payments security:** PCI DSS **SAQ-A** — never touch card data; use hosted/redirect checkout (Stripe Checkout / Payment Element, bKash & EPS redirect). Idempotent webhooks.
- **App security:** OWASP ASVS L2 / Top 10; 2FA for organizers/admins; audit log.
- **Ticket codes:** QR (ISO/IEC 18004, ECC level M/Q) + **Code128** (1D, readable by cheap laser handhelds). Signed payloads (HMAC) so offline scanners can verify without the server.
- **Wallets:** Apple Wallet (.pkpass) and Google Wallet (Event Ticket class).
- **High-demand sales:** virtual waiting room + inventory holds with expiry; rate limiting; bot protection (Cloudflare Turnstile).
- **Bangladesh compliance (confirm with an accountant/lawyer):** 15% VAT on platform service fees, trade licence/TIN/BIN for organizers, Consumer Rights Protection Act 2009 refunds, Bangladesh Bank rules for payment aggregators, local data-protection law.
- **Localisation:** English + বাংলা UI, BDT formatting (৳1,25,000 lakh grouping), Asia/Dhaka timezone, Bangla numerals optional.

## 3. Positioning — how we win
1. **"Know your payout before you sell."** Public pricing page + calculator inside the event wizard.
2. **Self-serve in 10 minutes**, with optional managed service for big shows.
3. **Fast payouts:** standard T+3 after event; verified organizers get weekly rolling payouts with a reserve.
4. **Tickets that always work:** QR + barcode, email + SMS + wallet, offline scanning, handheld scanners.
5. **Fair access:** per-buyer limits, OTP-verified phone, name-on-ticket option, waiting room, official transfer (no scalper resale above face value).
6. **Bangla-first, mobile-first UX** that loads fast on 4G.

## 4. Subscription plans & commission engine

### Plans (seed values — all editable in admin)
| Plan | Monthly | Commission on paid tickets | Per-ticket fixed | Includes |
|---|---|---|---|---|
| **Free / Starter** | ৳0 | 6% | ৳10 | Free events 0%, GA tickets, email tickets, PWA scanner, standard payout T+5 |
| **Growth** | ৳2,999 | 4% | ৳8 | Seat maps, promo codes, SMS bundle (500), 3 team members, T+3 payout |
| **Pro** | ৳9,999 | 2.5% | ৳5 | Wallet passes, custom branding/subdomain, unlimited team, waiting room, weekly payouts, API |
| **Enterprise** | Custom | Negotiated | Negotiated | Dedicated manager, on-site scanners & staff, printed tickets |
| **Pay-per-event** | One-off fee by attendee band | Pro-level rate | — | For one-time organizers |

Extra levers: **volume tiers** (rate drops as expected attendees grow, e.g. 1–500, 501–2,000, 2,001–10,000, 10,000+), **per-ticket fee cap** for high-value tickets, **fee mode** per event: *pass to buyer* or *absorb*.

### Facilities / add-ons (priced per event or per unit)
Seat map, SMS per message, wallet passes, featured listing, printed tickets/wristbands, scanner rental, on-site staff, waiting room (if not in plan).

### Calculation (stored as integer paisa; rules snapshotted onto each order)
```
gross            = Σ (ticket_price × qty)                      per ticket type
rate             = plan.base_rate adjusted by attendee tier
commission       = Σ min(price × rate + per_ticket_fixed, per_ticket_cap) × qty
gateway_fee      = Σ by expected payment mix (bKash %, EPS %, Stripe % + fixed) — from gateway_fee_rules
addons           = Σ facility costs (+ SMS = attendees × messages × unit price)
vat              = vat_rate × (commission + addons)
buyer_pays/ticket= price + (commission + gateway share)/ticket   if fee_mode = pass_on
organizer_payout = gross − (fee_mode=absorb ? commission + gateway_fee : 0) − addons − vat − subscription share (if any)
```
The calculator shows: buyer price per ticket type, platform fee, gateway fee, VAT, add-ons, net payout, effective %, and a **"compare plans"** row that recommends the cheapest plan for that event size.

---

## 5. UI/UX direction
- **Principles:** search-first, one primary action per screen, prices always all-in, 3-tap checkout on mobile, skeleton loaders, no dead links, past events auto-hidden.
- **Visual system:** design tokens (CSS vars in Tailwind 4 `@theme`), one bold brand colour + neutral greys, 8-pt spacing, Inter + Hind Siliguri (Bangla), 12–16px radii, light & dark mode, Lucide icons, Framer Motion micro-interactions (respect `prefers-reduced-motion`).
- **Key screens:** Home (search bar, city chips, "This weekend", categories, trending) · Search/browse with filters (city, date, category, price, free) · Event page (sticky "Get tickets" bar, all-in prices, venue map, organizer badge) · Seat picker (zoom/pan SVG, list fallback) · Checkout (guest allowed, phone OTP, payment choice, countdown hold timer) · Ticket wallet ("My tickets", offline-cached) · Organizer dashboard (sales today, check-ins live, payout balance) · Event wizard (5 steps with live fee preview) · Scanner PWA (full-screen camera, big green/red result, haptics, sound).
- **Responsive:** mobile bottom nav for buyers; collapsible sidebar for organizers; tested at 360, 768, 1280, 1920.

## 6. Database plan (MySQL 8, InnoDB, utf8mb4)
Money = `BIGINT UNSIGNED` paisa; IDs = `BIGINT` + public `ulid` columns for URLs/codes; soft deletes on business tables; all timestamps UTC, display Asia/Dhaka.

**Identity & orgs:** `users` (phone, phone_verified_at, locale), `organizations` (slug, legal_name, trade_licence, tin, bin, kyc_status, verified_at), `organization_user` (role: owner/manager/finance/scanner), `payout_accounts` (type bank/bkash, encrypted details, verified), Spatie `roles/permissions`.

**Billing:** `plans`, `plan_features`, `plan_commission_tiers` (min/max attendees, rate_bps, fixed, cap), `subscriptions` (org, plan, status, period, gateway ref), `subscription_invoices`, `addons`, `event_addons`, `gateway_fee_rules` (gateway, method, percent_bps, fixed), `tax_rules`.

**Catalogue:** `categories`, `cities`, `venues` (address, lat/lng, capacity), `seat_maps` (venue, JSON layout, version), `seat_sections`, `seats` (section, row, number, x, y, price_zone), `events` (org, venue, title, slug, status draft/review/published/cancelled/ended, starts_at, ends_at, timezone, fee_mode, plan snapshot, is_featured, sales_start/end, visibility), `event_sessions` (multi-day/recurring), `ticket_types` (event, name, price, qty, min/max per order, sale window, is_seated, price_zone), `promo_codes`, `event_media`, `event_questions` (custom checkout fields).

**Sales:** `carts`/`inventory_holds` (ticket_type or seat, qty, expires_at, session), `orders` (ulid, buyer, status pending/paid/failed/refunded/partially_refunded, subtotal, fees, vat, discount, total, fee_snapshot JSON, gateway, idempotency_key), `order_items`, `payments` (gateway, gateway_txn_id UNIQUE, amount, status, raw payload), `payment_webhooks` (dedupe by event id), `refunds`, `tickets` (ulid, order_item, event, seat_id nullable, holder name/phone, code UNIQUE, short_code UNIQUE for barcode, status valid/used/void/transferred, signature), `ticket_transfers`, `attendee_answers`.

**Entry:** `gates`, `scanner_devices` (org, name, token, last_sync_at), `scan_logs` (ticket, device, gate, result, scanned_at, synced_at, offline bool) — unique "first valid scan wins".

**Money out:** `ledger_entries` (double-entry style: org, order, type sale/fee/vat/refund/payout/adjustment, amount, balance_after), `settlements` (org, event, period, gross, deductions, net, status), `payouts` (settlement, account, amount, status, reference).

**Comms & platform:** `notifications` (Laravel), `sms_logs`, `email_logs`, `waiting_room_entries`, `activity_log` (Spatie), `pages` (CMS), `settings`.

Key indexes/constraints: `UNIQUE(event_id, seat_id)` on active tickets, `UNIQUE(gateway, gateway_txn_id)`, `events(status, starts_at, city_id)`, fulltext on `events(title, description)`.

## 7. Backend architecture
- **Structure:** `app/Domain/{Billing,Events,Orders,Payments,Tickets,Scanning,Payouts}` with Actions (single-purpose classes), DTOs, Enums, Policies; controllers stay thin.
- **Payment layer:** `PaymentGateway` interface → `BkashGateway`, `EpsGateway`, `StripeGateway`; `initiate()`, `verify()`, `refund()`, `handleWebhook()`. All callbacks re-verify server-to-server before marking paid. Idempotency keys; queued fulfilment.
- **Fee engine:** `FeeCalculator` pure service (unit-tested heavily) used by calculator UI, checkout, and settlements; returns a `FeeBreakdown` DTO that is snapshotted on the order.
- **Inventory:** holds with `SELECT … FOR UPDATE` in a transaction + Redis atomic counters for hot events; scheduled job releases expired holds; Reverb broadcasts seat changes.
- **Tickets:** code = ULID; QR payload `T1.{ulid}.{hmac8}`; barcode = 12-digit `short_code` (Code128); PDF via DomPDF/Browsershot; `endroid/qr-code` + `picqer/php-barcode-generator`; wallet passes via a pkpass library + Google Wallet REST.
- **Notifications:** Brevo (SMTP mailer + API for templates/webhooks), `SmsChannel` with driver interface (e.g. SSL Wireless / BulkSMSBD / Alpha SMS — pick one), all queued with retries.
- **Queues:** Redis queue; Horizon in production (Linux). Locally on Windows use `queue:work` (Horizon needs pcntl).
- **APIs:** Sanctum token API for scanner PWA/native app (`/api/scanner/*`), versioned.
- **Packages:** `inertiajs/inertia-laravel`, `tightenco/ziggy`, `filament/filament:^4`, `spatie/laravel-permission`, `spatie/laravel-medialibrary`, `spatie/laravel-activitylog`, `spatie/laravel-data`, `laravel/sanctum`, `laravel/reverb`, `laravel/horizon`, `stripe/stripe-php`, `endroid/qr-code`, `picqer/php-barcode-generator`, `barryvdh/laravel-dompdf`. Frontend: React 19, TypeScript, shadcn/ui, TanStack Query (for scanner), `html5-qrcode` or `@zxing/browser`, Workbox (PWA), react-zoom-pan-pinch (seat map).

---

## 8. Phase-by-phase Claude Code prompts
How to use: run one phase per Claude Code session, start each in **plan mode**, review, then let it implement. Commit after each phase. Each prompt assumes `docs/PRODUCT.md` (created in Phase 0) as the source of truth.

### Phase 0 — Foundations
```
Set up the foundations for Ticketbari, a self-serve event ticketing platform for Bangladesh, in this fresh Laravel 13 app.
1. git init, install Laravel Boost (composer require laravel/boost --dev; php artisan boost:install) and follow its guidelines.
2. Switch DB to MySQL 8 (utf8mb4, timezone UTC; app display timezone Asia/Dhaka). Use Laragon's MySQL; database "ticket_booking".
3. Install Inertia + React 19 + TypeScript + Tailwind 4 + shadcn/ui + Ziggy; Vite SSR-ready. Install Filament 4 at /admin, spatie/laravel-permission, laravel/sanctum, spatie/laravel-activitylog, spatie/laravel-data.
4. Create config/brand.php (name, tagline, colors, support email/phone, legal entity) and use it everywhere instead of hardcoded names.
5. Set up localisation: en + bn JSON translations, a locale switcher, BDT money helper (paisa integers, lakh grouping, ৳ symbol).
6. Create docs/PRODUCT.md capturing: brand description, the competitor gaps (public pricing, self-serve, QR+barcode, SMS+wallet, offline scan, fair refunds), plans & fee formula, chosen stack. Future phases will read it.
7. Add Pint, PHPUnit feature-test base, GitHub Actions CI (lint, test, build), .env.example entries for bKash, EPS, Stripe, Brevo, SMS.
Do not build features yet. Finish with tests passing and `npm run build` succeeding.
```

### Phase 1 — Design system & UI/UX (static screens with mock data)
```
Read docs/PRODUCT.md. Build an award-quality, mobile-first design system and the key screens for Ticketbari using Inertia + React + Tailwind 4 + shadcn/ui, with mock data only (no backend logic).
Design system: tokens in Tailwind @theme (one bold brand colour, neutrals, success/warn/danger), light+dark mode, Inter + Hind Siliguri fonts, 8pt spacing, radii, shadows, motion (respect prefers-reduced-motion). Components: Button, Input, Select, DatePicker, Badge, Card, EventCard, PriceTag (always all-in price), Stepper, Sheet/Drawer, Dialog, Toast, Skeleton, EmptyState, Tabs, DataTable, StatCard, CountdownTimer, BottomNav.
Screens: Home (search-first hero, city chips, "This weekend", categories, trending, organizer CTA), Browse/search with filters, Event detail (sticky Get Tickets bar, ticket types with all-in prices, venue map, organizer badge, share), Seat picker (SVG zoom/pan + accessible list fallback), Checkout (guest, phone OTP step, payment method cards for bKash / EPS / Card, hold countdown, fee breakdown), Order success, My Tickets (QR + barcode card, add to wallet, offline note), Organizer dashboard shell (sidebar, KPIs), Pricing page with a fee calculator UI.
Requirements: WCAG 2.2 AA, works at 360/768/1280/1920, LCP-friendly (lazy images, responsive srcset), en/bn toggle. Add a /styleguide page showing all components. Keep it simple, clean and fast.
```

### Phase 2 — Database schema & models
```
Read docs/PRODUCT.md. Implement the full MySQL schema for Ticketbari as migrations, Eloquent models, enums, factories and seeders.
Tables: (list from section 6 of the plan — paste it here).
Rules: money as BIGINT UNSIGNED paisa with a Money cast; public ULID columns for URLs and ticket codes; soft deletes on business tables; proper FKs, indexes (events status/starts_at/city_id, fulltext title/description), UNIQUE(gateway, gateway_txn_id), UNIQUE active seat per event, UNIQUE ticket code and short_code. PHP backed enums for all statuses. Model relationships, casts, and scopes (published, upcoming, inCity). Seeders: cities of Bangladesh, categories, 4 plans with commission tiers, gateway_fee_rules, VAT 15%, demo organizer with 10 events, a venue with a seat map. Write model/relationship tests. Run migrate:fresh --seed successfully.
```

### Phase 3 — Auth, roles & organizer onboarding
```
Implement authentication and organizer onboarding for Ticketbari.
- Buyer: email or phone sign-up/login, phone OTP via the SMS driver (create SmsManager with a "log" driver now and an interface for the local provider), Google login optional, guest checkout supported later.
- Roles (spatie/permission): super_admin, admin, support, finance; organization roles owner, manager, finance, scanner (scoped per organization).
- Organizer onboarding wizard (Inertia): create organization, profile & logo, KYC (trade licence, NID/TIN/BIN uploads via medialibrary), payout account (bank or bKash, encrypted), choose plan (links to Phase 4). Status: pending → verified/rejected by admin.
- Team invites by email/phone with role. 2FA (TOTP) for organizers and admins. Activity log on sensitive actions. Policies for every model. Feature tests for each flow.
```

### Phase 4 — Plans, subscriptions & commission calculator
```
Read docs/PRODUCT.md (plans & fee formula). Build the billing core of Ticketbari.
1. FeeCalculator service (pure, fully unit-tested) returning a FeeBreakdown DTO: inputs = plan, ticket types (price, qty), expected attendees, fee_mode (pass_on/absorb), expected payment mix, add-ons (seat map, SMS count, wallet, featured, scanners, staff). Applies attendee tiers, per-ticket fixed fee, per-ticket cap, gateway fees from gateway_fee_rules, VAT from tax_rules. Outputs buyer price per type, commission, gateway fee, VAT, add-ons, net payout, effective %, and a cheapest-plan recommendation.
2. Public /pricing page with an interactive calculator (React, debounced POST to a calculator endpoint) and a plan comparison table.
3. Organizer subscription management: choose/upgrade/downgrade plan, proration, invoices (PDF), pay via Stripe or bKash; free plan by default. Pay-per-event option.
4. Admin (Filament): CRUD for plans, tiers, add-ons, gateway fee rules, tax rules; changes never alter past orders (orders snapshot the breakdown).
Tests: at least 25 calculator cases including edge cases (free tickets, cap hit, absorb mode, tier boundaries, rounding to paisa).
```

### Phase 5 — Event creation wizard & seat map designer
```
Build the organizer event wizard for Ticketbari (Inertia + React), self-serve, publishable in under 10 minutes.
Steps: 1) Basics (title, category, description rich text, cover image with crop, tags), 2) When & where (venue search/create with map pin, sessions for multi-day), 3) Tickets (types, price, quantity, min/max per order, sale windows, GA or seated, promo codes, custom checkout questions), 4) Fees & payout (live FeeCalculator panel: buyer price, our fee, VAT, net payout; fee mode toggle; add-ons), 5) Review & publish (preview as buyer). Autosave drafts.
Seat map designer: drag-and-drop sections/rows/seats on an SVG canvas, price zones, accessible seats, holds/kills, save versioned JSON layout to seat_maps/seats; reusable per venue.
Event lifecycle: draft → in_review (auto-approve for verified organizers) → published → ended/cancelled; duplicate event; cancel flow triggers refunds (Phase 7). Feature tests.
```

### Phase 6 — Discovery & event pages
```
Make discovery fast for Ticketbari: home feed (featured, this weekend, near you by city, categories, trending by sales velocity), search with MySQL fulltext + filters (city, date range, category, price, free, online), SEO-friendly event URLs, Open Graph/Twitter cards, schema.org Event JSON-LD, sitemap.xml, past events auto-hidden by a scheduled job, organizer public profile pages, follow organizer. Cache hot queries (Redis), paginate with cursor, responsive images (WebP/AVIF via medialibrary conversions). Lighthouse mobile ≥ 90 on home and event pages.
```

### Phase 7 — Cart, holds, checkout & payments
```
Implement checkout and payments for Ticketbari.
- Inventory holds: transactional SELECT ... FOR UPDATE, 10-minute hold with countdown, scheduled release of expired holds, Reverb broadcast for seat availability, per-buyer limits, phone OTP before payment for high-demand events.
- Checkout: guest or logged-in, attendee names (optional per event), custom questions, promo codes, all-in total with fee breakdown from FeeCalculator snapshotted to the order.
- PaymentGateway interface with BkashGateway (Tokenized Checkout: grant token, create, execute, query, refund), EpsGateway (initialize, verify, refund per EPS API docs), StripeGateway (Checkout/Payment Element, webhooks). Server-side verification on every callback, idempotency keys, webhook dedupe table, retry-safe queued OrderFulfilled job.
- Refunds: full/partial, organizer-initiated or admin, back to original method; fees refunded when organizer cancels.
- Ledger entries for every sale, fee, VAT and refund.
Sandbox credentials from .env. Feature tests with faked gateway HTTP responses covering success, failure, cancel, duplicate webhook, and hold expiry race.
```

### Phase 8 — Tickets & delivery
```
Generate and deliver tickets for Ticketbari.
- Each ticket: ULID code, signed QR payload "T1.{ulid}.{hmac}" (secret per event, so offline scanners can verify), 12-digit Code128 short_code, holder name, seat, gate info.
- Render: QR (endroid/qr-code, ECC Q) + Code128 barcode (picqer) on a branded mobile-friendly PDF and on the My Tickets page (works offline via service worker cache).
- Delivery (queued, retried, logged): email via Brevo SMTP with Blade/MJML template + PDF attachment; SMS via the local provider driver with short link and short_code; Apple Wallet .pkpass and Google Wallet event ticket.
- Ticket transfer to another phone/email (invalidates old code, issues new), resend tickets, find my tickets by phone + OTP.
- Implement the real SMS provider driver (config-selectable) and Brevo webhooks for bounces. Tests.
```

### Phase 9 — Scanner PWA (offline, camera + handheld)
```
Build the gate scanner as an installable PWA at /scan for Ticketbari.
- Login with organization scanner role; pick event + gate; device registered in scanner_devices with a Sanctum token.
- Download an offline manifest: ticket codes, short_codes, statuses and the event HMAC key, stored in IndexedDB; delta sync every 30s when online.
- Input: camera scanning of QR and Code128 (@zxing/browser), plus USB/Bluetooth HID handheld scanners (keyboard-wedge listener, Enter-terminated), plus manual code entry.
- Validation offline: verify HMAC, check local status; show full-screen GREEN (valid, holder name, ticket type, seat) / RED (used — show when & which gate / invalid / wrong event) with sound + vibration. Queue scan logs and sync; server resolves conflicts first-valid-scan-wins and flags duplicates.
- Live dashboard for organizers: check-ins per gate, per ticket type, entry rate chart (Reverb).
Workbox service worker, works in airplane mode, large tap targets, one-hand use. Tests for the API and conflict resolution.
```

### Phase 10 — Organizer dashboard, attendees & payouts
```
Build the organizer back office for Ticketbari: KPIs (sales today, revenue, tickets sold vs capacity, check-ins), sales charts by day and ticket type, attendee list with search/filter/export CSV, order lookup & refund, promo code management, team management, messaging attendees (email/SMS with cost preview from add-on pricing), payout centre (balance from ledger, settlement statements per event with full fee breakdown, payout history, request payout per plan schedule), downloadable VAT invoices. Settlement job: after event end + plan delay, create settlement and payout records; finance admin approves in Filament. Tests for ledger balances and settlement math.
```

### Phase 11 — Super-admin (Filament 4)
```
Build the Filament 4 admin for Ticketbari: dashboard (GMV, revenue, fees, active events, top organizers), organizations & KYC review queue, events moderation (approve/reject/feature/cancel), orders & refunds, payments & webhook logs, settlements & payout approvals with export for bank/bKash bulk transfer, plans/tiers/add-ons/fee rules/tax rules, categories/cities/venues, CMS pages, banners, SMS/email logs, activity log viewer, impersonate organizer (logged), role & permission management. Every money action requires a reason and is audited.
```

### Phase 12 — Fair access & high-demand sales
```
Add fair-access features to Ticketbari: virtual waiting room for flagged events (queue tokens, randomised entry at sale start, Redis-backed, position page), Cloudflare Turnstile on checkout, rate limits per IP/phone, per-buyer and per-phone limits across orders, optional name-on-ticket with ID check at gate, official transfer only (cap price at face value if resale is enabled), rotating QR option for premium events (TOTP-style refresh in the app). Load test checkout with k6 (target: 500 concurrent buyers, no oversell).
```

### Phase 13 — Hardening & launch
```
Prepare Ticketbari for production: security review against OWASP ASVS L2 (headers/CSP, CSRF, mass assignment, authorization tests for every route), encrypted sensitive columns, backups, Sentry error tracking, Horizon + Redis + Reverb on a Linux server (Forge/Ploi or Docker), queues supervised, scheduled jobs, CDN for media, Lighthouse/WCAG audit fixes, Bangla copy review, legal pages (terms, privacy, refund policy, organizer agreement) templates, status page, analytics (privacy-friendly), seed production plans. Write a runbook in docs/OPERATIONS.md.
```

### Phase 14 — Later (growth)
Flutter scanner + buyer app (reuse `/api`), organizer public API & webhooks, embeddable checkout widget, affiliate/referral tracking, recurring events, merch & add-ons, AI event description writer, Nagad direct if EPS coverage is insufficient.

---

## 9. Verification (per phase)
- `php artisan test` green; `vendor/bin/pint --test`; `npm run build`.
- `php artisan migrate:fresh --seed` works on MySQL.
- Manual run in Laragon (`http://ticket-booking.test`): buy a ticket with each gateway in sandbox → receive email + SMS (log driver) → scan in PWA online and in airplane mode → second scan shows "already used" → settlement shows correct net payout matching the calculator.
- Lighthouse mobile ≥ 90 (performance, accessibility) on home, event, checkout.
- Fee engine: calculator output for a sample event equals the settlement statement to the paisa.
