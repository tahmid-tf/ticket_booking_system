<?php

namespace App\Http\Controllers;

use App\Enums\FeeMode;
use App\Http\Requests\CalculateFeesRequest;
use App\Models\Addon;
use App\Models\Plan;
use App\Support\Billing\FeeCalculator;
use App\Support\Billing\FeeQuote;
use App\Support\Billing\TicketLine;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Use the same fee calculator for the initial pricing example and for estimates requested
 * as visitors edit their ticket mix.
 */
class PricingController extends Controller
{
    /**
     * Example event the calculator opens with.
     */
    private const DEFAULT_TICKETS = [['General', 100000, 400], ['VIP', 300000, 100]];

    public function __construct(private FeeCalculator $calculator) {}

    public function show(): Response
    {
        $plans = $this->availablePlans();
        $starter = $plans->firstWhere('slug', 'starter') ?? $plans->first();

        return Inertia::render('pricing', [
            'plans' => $plans->map(fn (Plan $plan) => [
                'slug' => $plan->slug,
                'name' => $plan->name,
                'description' => $plan->description,
                'monthly_price' => $plan->monthly_price,
                'per_event_price' => $plan->per_event_price,
                'commission_bps' => $plan->commission_bps,
                'per_ticket_fixed' => $plan->per_ticket_fixed,
                'per_ticket_cap' => $plan->per_ticket_cap,
                'payout_delay_days' => $plan->payout_delay_days,
                'features' => $plan->features ?? [],
                'tiers' => $plan->commissionTiers->map->only(['min_attendees', 'max_attendees', 'commission_bps'])->values(),
            ])->values(),
            'addons' => Addon::active()->get(['slug', 'name', 'description', 'pricing', 'price', 'unit_label']),
            'defaults' => [
                'plan' => $starter?->slug,
                'fee_mode' => FeeMode::PassOn->value,
                'tickets' => array_map(fn (array $ticket) => ['name' => $ticket[0], 'price' => $ticket[1], 'quantity' => $ticket[2]], self::DEFAULT_TICKETS),
                'addons' => (object) [],
            ],
            'initial' => $starter ? $this->result(new FeeQuote(
                $starter,
                array_map(fn (array $ticket) => new TicketLine(...$ticket), self::DEFAULT_TICKETS),
            )) : null,
        ]);
    }

    public function calculate(CalculateFeesRequest $request): JsonResponse
    {
        return response()->json($this->result($request->toQuote()));
    }

    /**
     * @return array{breakdown: array<string, mixed>, comparison: list<array{plan: string, name: string, plan_cost: int, payout: int, net: int}>}
     */
    private function result(FeeQuote $quote): array
    {
        return [
            'breakdown' => $this->calculator->calculate($quote)->toArray(),
            'comparison' => array_map(fn (array $row) => [
                'plan' => $row['plan']->slug,
                'name' => $row['plan']->name,
                'plan_cost' => $row['plan_cost'],
                'payout' => $row['breakdown']->payout,
                'net' => $row['net'],
            ], $this->calculator->comparePlans($quote, $this->availablePlans())),
        ];
    }

    /**
     * @return Collection<int, Plan>
     */
    private function availablePlans(): Collection
    {
        return once(fn () => Plan::available()->with('commissionTiers')->get());
    }
}
