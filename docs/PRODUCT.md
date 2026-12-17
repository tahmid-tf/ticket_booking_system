# Ticketbari — Product Brief

Source of truth for every build phase. Read this before planning any feature.
The full audit, schema and phase prompts live in [BUILD_PLAN.md](BUILD_PLAN.md).

## What we are building
A self-serve event ticketing platform for Bangladesh. Organizers create events, sell tickets, scan entries and get
paid fast, with every fee shown upfront. Fans buy in seconds with bKash, cards or international cards, and get tickets
with QR codes and barcodes that work offline.

Event types: concerts, comedy, festivals, workshops, conferences, university fests, sports.

**Brand promise:** clear prices, fast payouts, fair access. No hidden fees, no scalpers.

## Why we win (competitor gaps)
| Gap in Tickify / Quicket | Our answer |
|---|---|
| No public pricing; fees hidden | Public pricing page + live commission calculator in the event wizard |
| Tickify onboarding is sales-led | Self-serve: publish an event in under 10 minutes |
| Payout timing undisclosed | Published payout schedule; faster rolling payouts for verified organizers |
| QR only, email only | QR **and** Code128 barcode; email + SMS + Apple/Google Wallet + PDF |
| Scanning detail thin | Offline PWA scanner with camera **and** USB/Bluetooth handheld scanners |
| Platform fee never refunded; 5% refund charge | Fees refunded when the organizer cancels; refund to original method |
| Stale listings, weak search | Search-first home, city/date filters, past events auto-hidden |

## Rules every feature follows
- **All-in prices:** the buyer sees the total (ticket + fees) from the first screen.
- **Money is integer paisa** (`BIGINT UNSIGNED`). Use `App\Support\Money` (PHP) and `resources/js/lib/money.ts` (TS). Never floats.
- **Fee rules are snapshotted** onto each order; changing a plan never changes past orders.
- **Times stored in UTC**, displayed in `config('brand.display_timezone')` (Asia/Dhaka).
- **Bilingual:** every user-facing string goes through `__()` / `useTrans().t()`; add Bangla to `lang/bn.json`.
- **Brand from config:** use `config('brand.*')`, never a hardcoded name.
- **Accessibility:** WCAG 2.2 AA. **Performance:** LCP < 2.5s, INP < 200ms, CLS < 0.1 on mid-range Android.
- **Payments:** never touch card data (PCI SAQ-A); verify every callback server-to-server; idempotent webhooks.

## Plans & commission (seed values, editable in admin)
| Plan | Monthly | Commission | Per ticket | Highlights |
|---|---|---|---|---|
| Free / Starter | ৳0 | 0% | ৳50 | Free events 0%, GA tickets, PWA scanner, payout T+5 |
| Growth | ৳2,999 | 0% | ৳50 | Seat maps, promo codes, 500 SMS, 3 team members, T+3 |
| Pro | ৳9,999 | 0% | ৳50 | Wallet passes, branding, waiting room, weekly payouts, API |
| Enterprise | Custom | 0% | ৳50 | Managed service, on-site scanners & staff |
| Pay-per-event | ৳4,999 per event | 0% | ৳50 | One-time organizers |

Levers: attendee-volume tiers, per-ticket fee cap, fee mode per event (**pass to buyer** or **absorb**).
Add-ons: seat map, SMS, wallet passes, featured listing, printed tickets, scanner rental, on-site staff, waiting room.

### Fee formula
```
gross            = Σ ticket_price × qty
commission       = Σ min(price × tier_rate + per_ticket_fixed, per_ticket_cap) × qty
gateway_fee      = Σ ticket_price × 2.5% × qty   (same rate for every payment method; editable per method in admin)
addons           = Σ add-on costs
vat              = vat_rate (15%) × (commission + addons)
buyer_pays       = price + gateway_fee + commission, rounded up to whole taka   when fee_mode = pass_on
                   e.g. 500 + 12.50 + 50 = 562.50 → 563
organizer_payout = gross − (absorb ? commission + gateway_fee : 0) − addons − vat
```

## Stack
- Laravel 13, PHP 8.4, MySQL 8 (tests use the `ticket_booking_test` database)
- Inertia v3 + React 19 + TypeScript + Tailwind 4 + shadcn/ui conventions (`components.json`), Ziggy routes
- Filament 5 admin at `/admin` (platform roles: super_admin, admin, support, finance)
- spatie/laravel-permission, spatie/laravel-activitylog, spatie/laravel-data, Laravel Sanctum (scanner API)
- Payments: bKash Tokenized Checkout, EPS, Stripe · Email: Brevo · SMS: local provider via driver
- Tickets: signed QR (`T1.{ulid}.{hmac}`) + 12-digit Code128 short code
- Scanner: installable PWA (offline, camera + HID handhelds); Flutter app later

## Key paths
- Brand: `config/brand.php` · Third-party credentials: `config/services.php`
- Locale: `app/Http/Middleware/SetLocale.php`, `lang/en.json`, `lang/bn.json`, `resources/js/hooks/use-trans.ts`
- Shared Inertia props: `app/Http/Middleware/HandleInertiaRequests.php`
- Pages: `resources/js/pages/*.tsx` · UI components: `resources/js/components/ui/`
