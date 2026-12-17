<?php

namespace Tests\Feature\Organizer;

use App\Enums\OrderStatus;
use App\Enums\OrganizationRole;
use App\Jobs\DeliverTickets;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Checkout\BuildsCheckouts;
use Tests\TestCase;

class CustomEntriesTest extends TestCase
{
    use BuildsCheckouts, RefreshDatabase;

    private Event $event;

    private TicketType $ticketType;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->event = $this->onSaleEvent(ticketAttributes: ['name' => 'General', 'quantity' => 3]);
        $this->ticketType = $this->event->ticketTypes()->sole();

        $organization = $this->event->organization;
        $organization->update(['kyc_submitted_at' => now()]);
        PayoutAccount::factory()->for($organization)->create();
        Subscription::factory()->for($organization)->for(Plan::factory())->create();

        $this->manager = $this->member(OrganizationRole::Manager, 'Nadia Manager');
    }

    public function test_an_organizer_adds_several_people_at_once_with_remarks(): void
    {
        $this->actingAs($this->manager)
            ->post(route('organizer.orders.custom.store', $this->event->ulid), [
                'entries' => [
                    ['ticket_type_id' => $this->ticketType->id, 'name' => 'Karim Ahmed', 'phone' => '01811111111', 'email' => 'karim@example.com'],
                    ['ticket_type_id' => $this->ticketType->id, 'name' => 'Sadia Islam', 'phone' => '01922222222', 'email' => ''],
                ],
                'remarks' => 'Sponsor guests',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('organizer.orders.index', ['event' => $this->event->ulid]));

        $orders = Order::with(['enteredBy', 'tickets'])->orderBy('id')->get();
        $this->assertCount(2, $orders);

        foreach ($orders as $order) {
            $this->assertSame(OrderStatus::Paid, $order->status);
            $this->assertTrue($order->enteredBy->is($this->manager));
            $this->assertSame('Sponsor guests', $order->remarks);
            $this->assertSame(0, $order->total);
            $this->assertCount(1, $order->tickets);
        }

        $this->assertSame(['Karim Ahmed', 'Sadia Islam'], $orders->pluck('tickets.0.holder_name')->all());
        $this->assertSame('+8801811111111', $orders[0]->buyer_phone);
        $this->assertSame(2, $this->ticketType->fresh()->quantity_sold);
        $this->assertSame(0, LedgerEntry::count(), 'Custom entries move no money.');
        Queue::assertPushed(DeliverTickets::class, 4);
    }

    public function test_order_history_filters_to_custom_entries(): void
    {
        $this->addEntries([['ticket_type_id' => $this->ticketType->id, 'name' => 'Karim Ahmed', 'phone' => '01811111111']]);
        Order::factory()->for($this->event)->create(['status' => OrderStatus::Paid, 'paid_at' => now(), 'buyer_name' => 'Online Buyer']);

        $this->actingAs($this->manager)->get(route('organizer.orders.index', ['status' => 'custom_entry']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)
            ->where('orders.data.0.custom_entry', true)
            ->where('filters.status', 'custom_entry'));

        $this->actingAs($this->manager)->get(route('organizer.orders.index', ['status' => 'paid']))->assertInertia(fn (Assert $page) => $page->has('orders.data', 2));
    }

    public function test_order_history_shows_who_added_a_custom_entry(): void
    {
        $this->addEntries([['ticket_type_id' => $this->ticketType->id, 'name' => 'Karim Ahmed', 'phone' => '01811111111']], 'Paid cash at the door');

        $this->actingAs($this->manager)->get(route('organizer.orders.index'))->assertInertia(fn (Assert $page) => $page
            ->where('orders.data.0.status', 'paid')
            ->where('orders.data.0.custom_entry', true)
            ->where('orders.data.0.gateway', 'Custom entry')
            ->where('orders.data.0.entered_by', 'Nadia Manager')
            ->where('orders.data.0.remarks', 'Paid cash at the door'));

        $this->actingAs($this->manager)->get(route('organizer.orders.show', Order::sole()->ulid))->assertInertia(fn (Assert $page) => $page
            ->where('order.custom_entry.by', 'Nadia Manager')
            ->where('order.custom_entry.remarks', 'Paid cash at the door'));
    }

    public function test_nothing_is_added_when_there_are_not_enough_tickets_left(): void
    {
        $entry = ['ticket_type_id' => $this->ticketType->id, 'name' => 'Guest', 'phone' => '01811111111'];

        $this->actingAs($this->manager)
            ->post(route('organizer.orders.custom.store', $this->event->ulid), ['entries' => array_fill(0, 4, $entry)])
            ->assertSessionHasErrors('entries');

        $this->assertSame(0, Order::count());
        $this->assertSame(0, $this->ticketType->fresh()->quantity_sold);
    }

    public function test_a_running_multi_day_event_still_takes_custom_entries(): void
    {
        $this->event->update(['starts_at' => now()->subDay(), 'ends_at' => now()->addDays(2)]);

        $this->actingAs($this->manager)->get(route('organizer.orders.custom'))->assertInertia(fn (Assert $page) => $page->has('events', 1));
        $this->addEntries([['ticket_type_id' => $this->ticketType->id, 'name' => 'Guest', 'phone' => '01811111111']]);

        $this->assertSame(1, Order::count());
    }

    public function test_no_custom_entries_once_the_event_has_ended(): void
    {
        $this->event->update(['starts_at' => now()->subHours(5), 'ends_at' => now()->subHour()]);

        $this->actingAs($this->manager)
            ->post(route('organizer.orders.custom.store', $this->event->ulid), ['entries' => [['ticket_type_id' => $this->ticketType->id, 'name' => 'Guest', 'phone' => '01811111111']]])
            ->assertSessionHasErrors('entries');

        $this->assertSame(0, Order::count());

        $this->actingAs($this->manager)->get(route('organizer.orders.custom'))->assertInertia(fn (Assert $page) => $page->has('events', 0));
    }

    public function test_each_entry_needs_a_valid_phone(): void
    {
        $this->actingAs($this->manager)
            ->post(route('organizer.orders.custom.store', $this->event->ulid), ['entries' => [['ticket_type_id' => $this->ticketType->id, 'name' => 'Guest', 'phone' => '12345']]])
            ->assertSessionHasErrors('entries.0.phone');
    }

    public function test_finance_members_cannot_add_custom_entries(): void
    {
        $finance = $this->member(OrganizationRole::Finance, 'Finance Person');

        $this->actingAs($finance)->get(route('organizer.orders.custom'))->assertForbidden();
        $this->actingAs($finance)
            ->post(route('organizer.orders.custom.store', $this->event->ulid), ['entries' => [['ticket_type_id' => $this->ticketType->id, 'name' => 'Guest', 'phone' => '01811111111']]])
            ->assertForbidden();
    }

    public function test_another_organizations_event_is_not_found(): void
    {
        $other = $this->onSaleEvent();

        $this->actingAs($this->manager)
            ->post(route('organizer.orders.custom.store', $other->ulid), ['entries' => [['ticket_type_id' => $other->ticketTypes()->value('id'), 'name' => 'Guest', 'phone' => '01811111111']]])
            ->assertNotFound();

        $this->assertSame(0, Order::count());
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private function addEntries(array $entries, ?string $remarks = null): void
    {
        $this->actingAs($this->manager)
            ->post(route('organizer.orders.custom.store', $this->event->ulid), ['entries' => $entries, 'remarks' => $remarks])
            ->assertSessionHasNoErrors();
    }

    private function member(OrganizationRole $role, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $this->event->organization->members()->attach($user, ['role' => $role]);

        return $user;
    }
}
