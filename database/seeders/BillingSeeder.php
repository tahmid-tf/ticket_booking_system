<?php

namespace Database\Seeders;

use App\Enums\AddonPricing;
use App\Enums\PaymentGateway;
use App\Models\Addon;
use App\Models\GatewayFeeRule;
use App\Models\Plan;
use App\Models\TaxRule;
use Illuminate\Database\Seeder;

/**
 * Plans, commission tiers, add-ons, gateway fees and VAT. Money in paisa,
 * rates in basis points. Values mirror docs/PRODUCT.md and are editable in admin.
 */
class BillingSeeder extends Seeder
{
    /** Attendee bands used for volume tiers: [min, max]. */
    private const BANDS = [[0, 500], [501, 2000], [2001, 10000], [10001, null]];

    /** Rate reduction per band, in bps. */
    private const BAND_DISCOUNTS = [0, 50, 100, 150];

    public function run(): void
    {
        $plans = [
            [
                'slug' => 'starter', 'name' => 'Starter', 'description' => 'Free to start. Pay only when you sell.',
                'monthly_price' => 0, 'commission_bps' => 600, 'per_ticket_fixed' => 1000, 'per_ticket_cap' => 30000,
                'payout_delay_days' => 5, 'sort_order' => 0,
                'features' => ['free_events' => true, 'email_tickets' => true, 'sms_tickets' => true, 'scanner_app' => true, 'team_members' => 1],
            ],
            [
                'slug' => 'growth', 'name' => 'Growth', 'description' => 'For regular organizers who want seating and promotions.',
                'monthly_price' => 299900, 'commission_bps' => 400, 'per_ticket_fixed' => 800, 'per_ticket_cap' => 25000,
                'payout_delay_days' => 3, 'sort_order' => 1,
                'features' => ['free_events' => true, 'email_tickets' => true, 'sms_tickets' => true, 'scanner_app' => true, 'seat_maps' => true, 'promo_codes' => true, 'sms_included' => 500, 'team_members' => 3],
            ],
            [
                'slug' => 'pro', 'name' => 'Pro', 'description' => 'For high-volume promoters and venues.',
                'monthly_price' => 999900, 'commission_bps' => 250, 'per_ticket_fixed' => 500, 'per_ticket_cap' => 20000,
                'payout_delay_days' => 1, 'sort_order' => 2,
                'features' => ['free_events' => true, 'email_tickets' => true, 'sms_tickets' => true, 'scanner_app' => true, 'seat_maps' => true, 'promo_codes' => true, 'sms_included' => 2000, 'wallet_passes' => true, 'custom_branding' => true, 'waiting_room' => true, 'weekly_payouts' => true, 'api' => true, 'team_members' => null],
            ],
            [
                'slug' => 'enterprise', 'name' => 'Enterprise', 'description' => 'Negotiated rates, on-site staff and a dedicated manager.',
                'monthly_price' => 0, 'commission_bps' => 200, 'per_ticket_fixed' => 500, 'per_ticket_cap' => 15000,
                'payout_delay_days' => 1, 'sort_order' => 3, 'is_public' => false,
                'features' => ['everything_in_pro' => true, 'dedicated_manager' => true, 'onsite_staff' => true, 'printed_tickets' => true, 'custom_rates' => true],
            ],
            [
                'slug' => 'pay-per-event', 'name' => 'Pay per event', 'description' => 'Pro rates for a single event, no subscription.',
                'monthly_price' => 0, 'per_event_price' => 499900, 'commission_bps' => 250, 'per_ticket_fixed' => 500, 'per_ticket_cap' => 20000,
                'payout_delay_days' => 3, 'sort_order' => 4,
                'features' => ['everything_in_pro' => true, 'single_event' => true],
            ],
        ];

        foreach ($plans as $attributes) {
            $plan = Plan::updateOrCreate(['slug' => $attributes['slug']], $attributes + ['is_public' => true, 'is_active' => true]);

            foreach (self::BANDS as $index => [$min, $max]) {
                $plan->commissionTiers()->updateOrCreate(['min_attendees' => $min], [
                    'max_attendees' => $max,
                    'commission_bps' => max(0, $plan->commission_bps - self::BAND_DISCOUNTS[$index]),
                ]);
            }
        }

        $addons = [
            ['seat-map', 'Seat map', 'Reserved seating with an interactive seat picker.', AddonPricing::PerEvent, 150000, null],
            ['sms', 'SMS tickets', 'Ticket link and code by SMS.', AddonPricing::PerUnit, 50, 'message'],
            ['wallet-passes', 'Wallet passes', 'Apple Wallet and Google Wallet tickets.', AddonPricing::PerEvent, 100000, null],
            ['featured', 'Featured listing (7 days)', 'Top placement on the home page and search.', AddonPricing::PerEvent, 300000, null],
            ['printed-tickets', 'Printed tickets', 'Printed tickets or wristbands.', AddonPricing::PerUnit, 2500, 'ticket'],
            ['scanner-rental', 'Handheld scanner rental', 'Laser barcode scanner, delivered and collected.', AddonPricing::PerUnit, 100000, 'device'],
            ['onsite-staff', 'On-site entry staff', 'Trained gate staff for the event.', AddonPricing::PerUnit, 250000, 'person'],
            ['waiting-room', 'Waiting room', 'Fair queue for high-demand sales.', AddonPricing::PerEvent, 500000, null],
        ];

        foreach ($addons as $order => [$slug, $name, $description, $pricing, $price, $unit]) {
            Addon::updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'description' => $description,
                'pricing' => $pricing,
                'price' => $price,
                'unit_label' => $unit,
                'is_active' => true,
                'sort_order' => $order,
            ]);
        }

        $gatewayRules = [
            [PaymentGateway::Bkash, 'bkash', 150, 0],
            [PaymentGateway::Eps, 'mobile_banking', 200, 0],
            [PaymentGateway::Eps, 'card_local', 250, 0],
            [PaymentGateway::Eps, 'internet_banking', 200, 0],
            [PaymentGateway::Stripe, 'card_international', 300, 0],
            [PaymentGateway::Free, 'free', 0, 0],
        ];

        foreach ($gatewayRules as [$gateway, $method, $percentBps, $fixed]) {
            GatewayFeeRule::updateOrCreate(['gateway' => $gateway, 'method' => $method], [
                'percent_bps' => $percentBps,
                'fixed' => $fixed,
                'is_active' => true,
            ]);
        }

        TaxRule::updateOrCreate(['code' => 'vat', 'effective_from' => '2025-07-01'], [
            'name' => 'VAT on platform service fees',
            'rate_bps' => 1500,
        ]);
    }
}
