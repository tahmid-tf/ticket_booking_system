<?php

namespace Tests\Feature\BackOffice;

use App\Enums\OrderStatus;
use App\Enums\OrganizationRole;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->onboarded()->verified()->create();
    }

    public function test_sales_are_grouped_by_dhaka_day(): void
    {
        // 23:30 in Dhaka on the 9th is 17:30 UTC: it belongs to the 9th, not the 10th.
        $this->travelTo('2026-12-10 06:00:00');
        $event = Event::factory()->published()->for($this->organization)->create(['starts_at' => now()->addWeek()]);
        $this->paidOrder($event, total: 120_000, quantity: 2, paidAt: '2026-12-09 17:30:00');
        $this->paidOrder($event, total: 60_000, quantity: 1, paidAt: '2026-12-10 01:00:00');
        $this->paidOrder($event, total: 99_000, quantity: 1, paidAt: '2026-12-10 02:00:00', status: OrderStatus::Refunded);

        $this->actingAs($this->member(OrganizationRole::Owner))
            ->get(route('organizer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('organizer/dashboard')
                ->where('kpis.sales_today', 60_000)
                ->where('kpis.sales_yesterday', 120_000)
                ->where('daily.28', ['date' => '2026-12-09', 'total' => 120_000, 'tickets' => 2])
                ->where('daily.29', ['date' => '2026-12-10', 'total' => 60_000, 'tickets' => 1])
                ->has('recentOrders', 3));
    }

    public function test_payouts_and_billing_are_hidden_when_switched_off(): void
    {
        config(['features.organizer_payouts' => false, 'features.organizer_billing' => false]);
        $this->actingAs($this->member(OrganizationRole::Owner));

        $this->get(route('organizer.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('organization.features', ['payouts' => false, 'billing' => false, 'refunds' => false]));
        $this->get(route('organizer.payouts.index'))->assertNotFound();
        $this->post(route('organizer.payouts.store', Event::factory()->create()->ulid))->assertNotFound();
        $this->get(route('organizer.billing'))->assertNotFound();
        $this->post(route('organizer.billing.plan'), ['plan' => 'growth'])->assertNotFound();
    }

    public function test_gate_staff_land_on_check_in(): void
    {
        $this->actingAs($this->member(OrganizationRole::Scanner))->get(route('organizer.dashboard'))->assertRedirect(route('organizer.scanner-dashboard'));
    }

    private function paidOrder(Event $event, int $total, int $quantity, string $paidAt, OrderStatus $status = OrderStatus::Paid): void
    {
        $type = TicketType::firstOrCreate(['event_id' => $event->id], TicketType::factory()->raw(['event_id' => $event->id]));
        $order = Order::factory()->for($event)->create(['organization_id' => $this->organization->id, 'status' => $status, 'total' => $total, 'paid_at' => $paidAt]);
        OrderItem::create(['order_id' => $order->id, 'ticket_type_id' => $type->id, 'quantity' => $quantity, 'unit_price' => intdiv($total, $quantity), 'total' => $total]);
    }

    private function member(OrganizationRole $role): User
    {
        $user = User::factory()->create();
        $this->organization->members()->attach($user, ['role' => $role]);

        return $user;
    }
}
