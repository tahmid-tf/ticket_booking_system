<?php

namespace Tests\Feature\BackOffice;

use App\Enums\ManagerPermission;
use App\Enums\OrderStatus;
use App\Enums\OrganizationRole;
use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use App\Models\Order;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Checkout\BuildsCheckouts;
use Tests\TestCase;

class OrdersTest extends TestCase
{
    use BuildsCheckouts, RefreshDatabase;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['features.refunds' => true]);

        $event = $this->onSaleEvent();
        $this->order = $this->buyThroughSandbox($event, 2);
        $this->onboard($event->organization);
    }

    public function test_orders_list_finds_an_order_by_reference(): void
    {
        $this->actingAs($this->member(OrganizationRole::Manager))
            ->get(route('organizer.orders.index', ['search' => strtolower($this->order->reference)]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('organizer/orders/index')
                ->has('orders.data', 1)
                ->where('orders.data.0.reference', $this->order->reference)
                ->where('orders.data.0.tickets', 2));
    }

    public function test_orders_list_filters_by_status(): void
    {
        $this->actingAs($this->member(OrganizationRole::Manager))
            ->get(route('organizer.orders.index', ['status' => 'paid']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('filters.status', 'paid'));

        $this->actingAs($this->member(OrganizationRole::Manager))
            ->get(route('organizer.orders.index', ['status' => 'refunded']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 0));
    }

    public function test_orders_list_hides_other_organizers_orders(): void
    {
        $other = $this->buyThroughSandbox($this->onSaleEvent());

        $this->actingAs($this->member(OrganizationRole::Owner))
            ->get(route('organizer.orders.index'))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.reference', $this->order->reference));

        $this->actingAs($this->member(OrganizationRole::Owner))->get(route('organizer.orders.show', $other->ulid))->assertNotFound();
    }

    public function test_gate_staff_cannot_see_orders(): void
    {
        $this->actingAs($this->member(OrganizationRole::Scanner))->get(route('organizer.orders.index'))->assertForbidden();
    }

    public function test_an_owner_refunds_the_whole_order(): void
    {
        $owner = $this->member(OrganizationRole::Owner);

        $this->actingAs($owner)
            ->post(route('organizer.orders.refund', $this->order->ulid), ['type' => 'full', 'include_fees' => true, 'reason' => 'Buyer cannot attend'])
            ->assertSessionHasNoErrors();

        $order = $this->order->fresh();
        $this->assertSame(OrderStatus::Refunded, $order->status);
        $this->assertSame([TicketStatus::Void, TicketStatus::Void], $order->tickets()->pluck('status')->all());
        $this->assertSame($owner->id, $order->refunds()->sole()->requested_by);
        $this->assertSame(RefundStatus::Succeeded, $order->refunds()->sole()->status);
    }

    public function test_a_partial_refund_needs_an_amount(): void
    {
        $this->actingAs($this->member(OrganizationRole::Owner))
            ->post(route('organizer.orders.refund', $this->order->ulid), ['type' => 'partial', 'reason' => 'Goodwill'])
            ->assertSessionHasErrors('amount');
    }

    public function test_finance_can_view_but_not_refund_orders(): void
    {
        $finance = $this->member(OrganizationRole::Finance);

        $this->actingAs($finance)->get(route('organizer.orders.show', $this->order->ulid))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canRefund', false));
        $this->actingAs($finance)->post(route('organizer.orders.refund', $this->order->ulid), ['type' => 'full', 'reason' => 'x'])->assertForbidden();
    }

    /**
     * The organizer area needs finished onboarding.
     */
    private function onboard(Organization $organization): void
    {
        $organization->update(['kyc_submitted_at' => now()]);
        PayoutAccount::factory()->for($organization)->create();
        Subscription::factory()->for($organization)->for(Plan::factory())->create();
    }

    public function test_a_manager_allowed_to_refund_refunds_the_whole_order(): void
    {
        $manager = $this->member(OrganizationRole::Manager);
        $this->order->organization->members()->updateExistingPivot($manager->id, ['permissions' => [ManagerPermission::Refunds->value]]);

        $this->actingAs($manager)
            ->post(route('organizer.orders.refund', $this->order->ulid), ['type' => 'full', 'include_fees' => true, 'reason' => 'Buyer cannot attend'])
            ->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::Refunded, $this->order->fresh()->status);
        $this->assertSame($manager->id, $this->order->refunds()->sole()->requested_by);
    }

    private function member(OrganizationRole $role): User
    {
        $user = User::factory()->create();
        $this->order->organization->members()->attach($user, ['role' => $role]);

        return $user;
    }
}
