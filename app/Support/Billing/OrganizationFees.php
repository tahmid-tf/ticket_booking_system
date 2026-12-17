<?php

namespace App\Support\Billing;

use App\Enums\EventStatus;
use App\Enums\PaymentGateway;
use App\Models\Event;
use App\Models\GatewayFeeRule;
use App\Models\Organization;
use App\Models\Plan;

/**
 * Turns an organization's fees (a flat service charge per ticket and one
 * gateway percentage) into the plan and gateway rule the fee calculator uses.
 * Plans still decide subscriptions and payout timing, never the fee amounts.
 */
final class OrganizationFees
{
    /** The single gateway rule every organization's prices use. */
    public const GATEWAY_METHOD = 'standard';

    /**
     * The plan to price with: the selling plan's slug and payout terms, with
     * this organization's service charge as the only commission.
     */
    public static function pricingPlan(Organization $organization, ?Plan $plan): Plan
    {
        $pricing = new Plan([
            'slug' => $plan?->slug ?? 'default',
            'commission_bps' => 0,
            'per_ticket_fixed' => $organization->serviceCharge(),
            'per_ticket_cap' => null,
            'per_event_price' => $plan?->per_event_price,
            'payout_delay_days' => $plan?->payout_delay_days,
        ]);

        return $pricing->setRelation('commissionTiers', collect());
    }

    public static function gatewayRule(Organization $organization): GatewayFeeRule
    {
        return new GatewayFeeRule([
            'gateway' => PaymentGateway::Bkash,
            'method' => self::GATEWAY_METHOD,
            'percent_bps' => $organization->gatewayFeeBps(),
            'fixed' => 0,
            'is_active' => true,
        ]);
    }

    /**
     * The fee part of an event's fee snapshot, frozen when it is published.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(Organization $organization): array
    {
        return [
            'commission_bps' => 0,
            'per_ticket_fixed' => $organization->serviceCharge(),
            'per_ticket_cap' => null,
            'tiers' => [],
            'gateway_rules' => [[
                'gateway' => PaymentGateway::Bkash->value,
                'method' => self::GATEWAY_METHOD,
                'percent_bps' => $organization->gatewayFeeBps(),
                'fixed' => 0,
            ]],
            'gateway_on_ticket_price' => true,
        ];
    }

    /**
     * Moves events already on sale to the organization's current fees. Buyer
     * prices change from the next purchase; orders already paid keep theirs.
     *
     * @return int how many events changed
     */
    public static function applyToEventsOnSale(Organization $organization): int
    {
        $events = $organization->events()
            ->where('status', EventStatus::Published)
            ->get()
            ->reject(fn (Event $event) => $event->hasEnded());

        foreach ($events as $event) {
            $event->update(['fee_snapshot' => [...($event->fee_snapshot ?? []), ...self::snapshot($organization), 'captured_at' => now()->toIso8601String()]]);
        }

        return $events->count();
    }
}
