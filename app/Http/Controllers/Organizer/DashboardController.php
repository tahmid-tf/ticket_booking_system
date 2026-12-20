<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\OrganizationRole;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Support\Payouts\PayoutLedger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The organizer's home: today's sales, the last 30 days, upcoming events.
 */
class DashboardController extends Controller
{
    private const CHART_DAYS = 30;

    /** Orders that brought money in (refunds are reported separately). */
    private const SOLD_STATUSES = [OrderStatus::Paid, OrderStatus::PartiallyRefunded];

    /**
     * Route gate staff and users without sales access to check-in before loading financial
     * data. Group sales by the organizer dashboard's local reporting day.
     */
    public function __invoke(Request $request, PayoutLedger $ledger): Response|RedirectResponse
    {
        $organization = $this->organization($request);

        if ($request->user()->roleIn($organization) === OrganizationRole::Scanner) {
            return redirect()->route('organizer.scanner-dashboard');
        }

        if (! $request->user()->can('viewSales', $organization)) {
            return redirect()->route('organizer.check-in.index');
        }

        $timezone = config('brand.display_timezone');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $daily = $this->dailySales($organization, $today->subDays(self::CHART_DAYS - 1));
        $todayKey = $today->toDateString();
        $yesterdayKey = $today->subDay()->toDateString();

        $upcoming = $organization->events()
            ->whereIn('status', [EventStatus::Published, EventStatus::InReview])
            ->where('starts_at', '>', now())
            ->withSum('ticketTypes as capacity', 'quantity')
            ->withSum('ticketTypes as sold', 'quantity_sold')
            ->orderBy('starts_at')
            ->limit(5)
            ->get();

        return Inertia::render('organizer/dashboard', [
            'kpis' => [
                'sales_today' => $daily[$todayKey]['total'] ?? 0,
                'sales_yesterday' => $daily[$yesterdayKey]['total'] ?? 0,
                'tickets_today' => $daily[$todayKey]['tickets'] ?? 0,
                'revenue_30_days' => (int) Order::where('organization_id', $organization->id)
                    ->whereIn('status', self::SOLD_STATUSES)
                    ->where('paid_at', '>=', $today->subDays(self::CHART_DAYS - 1)->utc())
                    ->sum('organizer_net'),
                'upcoming_sold' => (int) $upcoming->sum('sold'),
                'upcoming_capacity' => (int) $upcoming->sum('capacity'),
                'available_payout' => $ledger->available($organization),
                'checked_in_today' => Ticket::whereIn('event_id', $organization->events()->select('id'))
                    ->where('status', TicketStatus::Used)
                    ->where('checked_in_at', '>=', $today->utc())
                    ->count(),
            ],
            'daily' => collect(range(self::CHART_DAYS - 1, 0))->map(function (int $daysAgo) use ($today, $daily) {
                $date = $today->subDays($daysAgo)->toDateString();

                return ['date' => $date, 'total' => $daily[$date]['total'] ?? 0, 'tickets' => $daily[$date]['tickets'] ?? 0];
            })->values(),
            'ticketTypes' => TicketType::whereIn('event_id', $upcoming->modelKeys())
                ->with('event:id,title')
                ->orderByDesc('quantity_sold')
                ->limit(6)
                ->get()
                ->map(fn (TicketType $type) => ['name' => $type->name, 'event' => $type->event->title, 'sold' => $type->quantity_sold, 'total' => $type->quantity]),
            'upcoming' => $upcoming->map(fn (Event $event) => [
                'ulid' => $event->ulid,
                'title' => $event->title,
                'status' => $event->status->value,
                'starts_at' => $event->starts_at->toIso8601String(),
                'sold' => (int) $event->sold,
                'capacity' => (int) $event->capacity,
            ]),
            'canAddCustomEntries' => $request->user()->can('addCustomEntries', $organization),
            'recentOrders' => Order::where('organization_id', $organization->id)
                ->whereNotNull('paid_at')
                ->with(['event:id,title', 'enteredBy:id,name'])
                ->withSum('items', 'quantity')
                ->latest('paid_at')
                ->limit(8)
                ->get()
                ->map(fn (Order $order) => [
                    'ulid' => $order->ulid,
                    'reference' => $order->reference,
                    'buyer' => $order->buyer_name,
                    'event' => $order->event->title,
                    'tickets' => (int) $order->items_sum_quantity,
                    'total' => $order->total,
                    'gateway' => $order->paymentLabel(),
                    'custom_entry' => $order->isCustomEntry(),
                    'entered_by' => $order->enteredBy?->name,
                    'status' => $order->status->value,
                    'paid_at' => $order->paid_at->toIso8601String(),
                ]),
        ]);
    }

    /**
     * Money taken and tickets sold per local calendar day.
     *
     * @return array<string, array{total: int, tickets: int}>
     */
    private function dailySales(Organization $organization, CarbonImmutable $from): array
    {
        // Asia/Dhaka has no daylight saving, so a fixed offset gives the local day.
        $offsetMinutes = $from->utcOffset();

        return Order::where('orders.organization_id', $organization->id)
            ->whereIn('orders.status', self::SOLD_STATUSES)
            ->where('orders.paid_at', '>=', $from->utc())
            ->leftJoinSub(
                DB::table('order_items')->groupBy('order_id')->selectRaw('order_id, sum(quantity) as tickets'),
                'item_counts',
                'item_counts.order_id',
                '=',
                'orders.id',
            )
            ->groupBy('day')
            ->selectRaw('date(date_add(orders.paid_at, interval ? minute)) as day, sum(orders.total) as total, sum(coalesce(item_counts.tickets, 0)) as tickets', [$offsetMinutes])
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->day => ['total' => (int) $row->total, 'tickets' => (int) $row->tickets]])
            ->all();
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
