<?php

namespace Tests\Feature\BackOffice;

use App\Enums\EventPayoutState;
use App\Enums\EventStatus;
use App\Enums\LedgerEntryType;
use App\Enums\OrderStatus;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\PayoutStatus;
use App\Filament\Resources\Payouts\Pages\ListPayouts;
use App\Filament\Resources\Payouts\Pages\ViewPayout;
use App\Filament\Resources\Payouts\PayoutResource;
use App\Http\Resources\TicketPassResource;
use App\Models\AuditEntry;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\Refund;
use App\Models\User;
use App\Notifications\EventCancelledNotification;
use App\Notifications\PayoutPaidNotification;
use App\Notifications\PayoutRejectedNotification;
use App\Notifications\PayoutRequestedNotification;
use App\Support\Billing\OrganizationFees;
use App\Support\Payouts\EventPayouts;
use App\Support\Payouts\PayoutCalculator;
use App\Support\Payouts\PayoutException;
use App\Support\Payouts\PayoutLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\Feature\Admin\CreatesStaff;
use Tests\Feature\Checkout\BuildsCheckouts;
use Tests\TestCase;

/**
 * An organizer asks to cancel an event, an admin sends the ticket money and
 * confirms, and the organizer refunds the buyers.
 */
class EventCancellationTest extends TestCase
{
    use BuildsCheckouts, CreatesStaff, RefreshDatabase;

    private const REASON = 'The headliner fell ill.';

    private Event $event;

    private Organization $organization;

    private User $owner;

    private EventPayouts $payouts;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();
        Storage::fake('local');

        $event = $this->onSaleEvent();
        $event->update(['fee_snapshot' => [...OrganizationFees::snapshot($event->organization), 'plan' => 'starter', 'vat_bps' => 1500]]);
        $this->event = $event->fresh();
        $this->organization = $this->event->organization;
        $this->organization->update(['kyc_submitted_at' => now()]);
        $this->owner = $this->member(OrganizationRole::Owner);
        $this->payouts = app(EventPayouts::class);
    }

    public function test_the_cancel_page_shows_what_is_sent_and_what_buyers_get_back(): void
    {
        $this->buyThroughSandbox($this->event, 2);

        $this->actingAs($this->owner)->get(route('organizer.events.cancellation', $this->event))
            ->assertInertia(fn (Assert $page) => $page
                ->component('organizer/events/cancel')
                ->where('youReceive', 98_485)
                ->where('owedToBuyers', 100_000)
                ->where('account', null)
                ->has('sections'));
    }

    public function test_an_account_is_needed_before_asking(): void
    {
        $this->buyThroughSandbox($this->event, 2);

        $this->ask()->assertSessionHasErrors('cancellation');
        $this->assertNull($this->event->fresh()->cancellation_requested_at);

        $this->account();
        $this->ask()->assertRedirect(route('organizer.payouts.index'))->assertSessionHasNoErrors();

        $request = Payout::sole();
        $this->assertTrue($request->is_cancellation);
        $this->assertSame([98_485, PayoutStatus::Pending, self::REASON], [$request->amount, $request->status, $request->request_note]);
        $this->assertSame(EventStatus::Published, $this->event->fresh()->status, 'Only an admin cancels the event.');
    }

    public function test_sales_stop_and_open_checkouts_close_while_an_admin_decides(): void
    {
        $staff = $this->staff();
        $this->holdTickets($this->event, [$this->event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();

        $this->ask()->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(0, $this->event->ticketTypes->first()->fresh()->quantity_held);
        $this->assertFalse($this->event->fresh()->isOnSale());
        $this->delete(route('organizer.events.cover.destroy', $this->event))->assertStatus(409);
        $this->get(route('organizer.events.index'))->assertInertia(fn (Assert $page) => $page->where('events.0.can_cancel', false)->where('events.0.cancellation_requested', true));
        Notification::assertSentTo($staff, PayoutRequestedNotification::class);
    }

    public function test_a_payment_that_arrives_after_the_request_is_refunded(): void
    {
        $payment = $this->startSandboxPayment($this->event);
        $this->account();
        $this->payouts->requestCancellation($this->event, $this->organization->defaultPayoutAccount(), $this->owner, self::REASON);

        $this->completeSandboxPayment($payment);

        $this->assertSame(OrderStatus::Failed, $payment->order->fresh()->status);
        $this->assertSame(PaymentStatus::Refunded, $payment->fresh()->status);
        $this->assertSame(0, LedgerEntry::count());
        $this->assertSame(0, $this->event->ticketTypes->first()->fresh()->quantity_held);
    }

    public function test_an_event_is_only_asked_to_be_cancelled_once(): void
    {
        $this->ask()->assertSessionHasNoErrors();
        $this->ask()->assertSessionHasErrors('cancellation');

        $this->assertSame(1, Payout::count());
    }

    public function test_only_published_events_that_have_not_ended_can_be_cancelled(): void
    {
        foreach ([['status' => EventStatus::Draft], ['status' => EventStatus::Published, 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]] as $attributes) {
            $this->event->update($attributes);
            $this->ask()->assertSessionHasErrors('cancellation');
        }

        $this->assertSame(0, Payout::count());
    }

    public function test_only_owners_can_ask(): void
    {
        foreach ([OrganizationRole::Manager, OrganizationRole::Finance] as $role) {
            $this->actingAs($this->member($role))->post(route('organizer.events.cancel', $this->event), ['reason' => self::REASON])->assertForbidden();
        }

        $stranger = User::factory()->create();
        Organization::factory()->onboarded()->verified()->create()->members()->attach($stranger, ['role' => OrganizationRole::Owner]);
        $this->actingAs($stranger)->post(route('organizer.events.cancel', $this->event), ['reason' => self::REASON])->assertNotFound();
    }

    public function test_an_admin_sends_the_money_and_the_event_is_cancelled(): void
    {
        $this->buyThroughSandbox($this->event, 2);
        $this->account();
        $this->ask();
        $staff = $this->signInAsStaff('finance');

        Livewire::test(ViewPayout::class, ['record' => $this->event->getRouteKey()])
            ->assertSee(self::REASON)
            ->assertSee('৳984.85')
            ->assertActionHidden('pay')
            ->callAction('cancelEvent', ['reference' => 'BKASH-9', 'proof' => UploadedFile::fake()->image('slip.jpg'), 'remarks' => 'Sorry to hear'])
            ->assertHasNoActionErrors()
            ->assertNotified('Event cancelled.')
            ->assertActionHidden('cancelEvent')
            ->assertActionHidden('reject');

        $event = $this->event->fresh();
        $this->assertSame([EventStatus::Cancelled, self::REASON, null], [$event->status, $event->cancellation_reason, $event->cancellation_requested_at]);
        $payout = Payout::sole();
        $this->assertSame([PayoutStatus::Paid, 98_485, 'BKASH-9', $staff->id], [$payout->status, $payout->amount, $payout->reference, $payout->processed_by]);
        $this->assertNotNull($payout->proof());
        $this->assertSame(0, $this->organization->balance());
        $this->assertSame(0, Refund::count(), 'The organizer refunds the buyers, not us.');
        $this->assertSame(1, AuditEntry::where('description', 'admin.cancellation.confirmed')->count());

        Notification::assertSentTo($this->owner, PayoutPaidNotification::class, fn (PayoutPaidNotification $notification) => str_contains(implode(' ', $notification->toMail($this->owner)->introLines), '৳1,000'));
        Notification::assertSentOnDemand(EventCancelledNotification::class, function (EventCancelledNotification $notification, array $channels, object $notifiable) {
            $mail = implode(' ', $notification->toMail($notifiable)->introLines);

            return $notifiable->routes['mail'] === 'rahim@example.com' && str_contains($mail, self::REASON) && str_contains($mail, 'your ticket price: ৳1,000.') && str_contains($mail, 'not refunded');
        });
    }

    public function test_a_confirmed_cancellation_cannot_be_confirmed_or_paid_again(): void
    {
        $this->buyThroughSandbox($this->event, 2);
        $this->account();
        $this->ask();
        $reviewed = $this->reviewed();
        $this->confirm($reviewed);

        foreach ([fn () => $this->confirm($this->reviewed()), fn () => $this->payouts->pay($this->event, $this->staff(), $this->reviewed(), 'X', $this->slip())] as $again) {
            try {
                $again();
                $this->fail('It was recorded twice.');
            } catch (PayoutException) {
                $this->assertSame(1, LedgerEntry::where('type', LedgerEntryType::Payout)->count());
            }
        }
    }

    public function test_nothing_is_cancelled_when_the_figures_changed_since_the_review(): void
    {
        $this->buyThroughSandbox($this->event, 2);
        $this->account();
        $this->ask();
        $reviewed = $this->reviewed();
        app(PayoutLedger::class)->adjust($this->organization, -10_000, 'Damage', $this->owner);

        try {
            $this->confirm($reviewed);
            $this->fail('An outdated amount was recorded.');
        } catch (PayoutException) {
            $this->assertSame(EventStatus::Published, $this->event->fresh()->status);
            $this->assertTrue(Payout::sole()->isOpen());
        }
    }

    public function test_an_event_without_sales_is_cancelled_without_a_payment(): void
    {
        $this->ask()->assertSessionHasNoErrors();
        $this->signInAsStaff('finance');

        Livewire::test(ViewPayout::class, ['record' => $this->event->getRouteKey()])
            ->callAction('cancelEvent', ['remarks' => null])
            ->assertHasNoActionErrors();

        $this->assertSame(EventStatus::Cancelled, $this->event->fresh()->status);
        $this->assertSame(0, Payout::sole()->amount);
        $this->assertSame(0, LedgerEntry::count());
    }

    /**
     * ৳984.85 earned, but ৳1,500 owed to us: nothing is sent, and only the
     * remaining ৳515.15 comes off the next event.
     */
    public function test_a_debt_larger_than_the_event_is_only_taken_once(): void
    {
        $this->buyThroughSandbox($this->event, 2);
        app(PayoutLedger::class)->adjust($this->organization, -150_000, 'Damage', $this->owner);
        $this->ask()->assertSessionHasNoErrors();
        $this->confirm($this->reviewed());

        $next = Event::factory()->published()->for($this->organization)->create(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);
        LedgerEntry::record($this->organization, LedgerEntryType::Sale, 200_000, ['event_id' => $next->id]);

        $this->assertSame(200_000 - 51_515, app(PayoutCalculator::class)->forEvent($next)->payable());
    }

    public function test_a_rejected_cancellation_puts_the_event_back_on_sale(): void
    {
        $this->buyThroughSandbox($this->event, 2);
        $this->account();
        $this->ask();
        $this->signInAsStaff('finance');

        Livewire::test(ViewPayout::class, ['record' => $this->event->getRouteKey()])
            ->callAction('reject', ['remarks' => 'Please call us first.'])
            ->assertHasNoActionErrors();

        $event = $this->event->fresh();
        $this->assertTrue($event->isOnSale());
        $this->assertSame('Please call us first.', Payout::sole()->remarks);
        $this->assertSame(98_485, $this->organization->balance());
        Notification::assertSentTo($this->owner, PayoutRejectedNotification::class, fn (PayoutRejectedNotification $notification) => str_contains($notification->toMail($this->owner)->subject, 'Cancellation rejected'));
        $this->assertSame(1, AuditEntry::where('description', 'admin.cancellation.rejected')->count());

        // Once it has taken place, its payout is an ordinary one.
        $event->update(['starts_at' => now()->subHours(5), 'ends_at' => now()->subHour()]);
        $this->assertSame(EventPayoutState::NotRequested, $this->state());
        $this->assertTrue(EventPayouts::events(EventPayoutState::NotRequested)->whereKey($event->id)->exists());
    }

    public function test_the_money_counts_as_under_review(): void
    {
        $this->buyThroughSandbox($this->event, 2);
        $this->account();
        $this->ask();

        $this->get(route('organizer.payouts.index'))->assertInertia(fn (Assert $page) => $page
            ->where('summary.held', 0)
            ->where('summary.in_payout', 98_485)
            ->where('summary.available', 0)
            ->where('events.data.0.state', 'cancellation_requested')
            ->where('events.data.0.can_request', false)
            ->where('events.data.0.owed_to_buyers', 100_000));
    }

    public function test_the_lists_agree_with_the_state_at_every_step(): void
    {
        $this->account();
        $this->buyThroughSandbox($this->event, 2);
        $this->ask();
        $this->assertListedOnlyUnder(EventPayoutState::CancellationRequested);
        $this->signInAsStaff('finance');

        Livewire::test(ListPayouts::class)
            ->assertSet('activeTab', 'cancelled')
            ->assertCanSeeTableRecords([$this->event])
            ->assertTableActionHasLabel('open', 'Review', $this->event)
            ->assertTableActionHasUrl('open', PayoutResource::getUrl('view', ['record' => $this->event]), $this->event)
            ->set('activeTab', 'requested')
            ->assertCanNotSeeTableRecords([$this->event]);
        $this->assertSame('1', PayoutResource::getNavigationBadge());

        $this->payouts->reject(Payout::sole(), $this->staff(), 'Please call us first.');
        $this->assertListedOnlyUnder(EventPayoutState::CancellationRejected);
        Livewire::test(ListPayouts::class)->set('activeTab', 'rejected')->assertCanSeeTableRecords([$this->event])
            ->assertTableActionHasLabel('open', 'View details', $this->event);

        $this->payouts->requestCancellation($this->event->fresh(), $this->organization->defaultPayoutAccount(), $this->owner, self::REASON);
        $this->confirm($this->reviewed());
        $this->assertListedOnlyUnder(EventPayoutState::Cancelled);
        Livewire::test(ListPayouts::class)->set('activeTab', 'cancelled')->assertCanSeeTableRecords([$this->event])
            ->assertTableActionHasLabel('open', 'View details', $this->event);
        $this->assertNull(PayoutResource::getNavigationBadge());
    }

    public function test_the_order_page_says_the_event_is_cancelled(): void
    {
        $this->account();
        $order = $this->buyThroughSandbox($this->event);
        $this->get(route('orders.show', $order))->assertInertia(fn (Assert $page) => $page->where('event.is_cancelled', false));

        $this->ask();
        $this->confirm($this->reviewed());

        $this->get(route('orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page->component('checkout/success')->where('event.is_cancelled', true));
    }

    public function test_tickets_of_a_cancelled_event_lose_their_code(): void
    {
        $this->account();
        $order = $this->buyThroughSandbox($this->event);
        $this->ask();
        $this->confirm($this->reviewed());

        $ticket = $order->tickets()->with(TicketPassResource::relations())->first();
        $pass = (new TicketPassResource($ticket))->resolve();

        $this->assertTrue($pass['event_cancelled']);
        $this->assertNull($pass['code']);
        $this->actingAs($this->owner)->post(route('organizer.check-in.scan', $this->event), ['code' => $ticket->qrPayload()])->assertStatus(409);
    }

    private function ask(): TestResponse
    {
        return $this->actingAs($this->owner)->post(route('organizer.events.cancel', $this->event), ['reason' => self::REASON]);
    }

    private function staff(): User
    {
        $staff = User::factory()->withTwoFactor()->create();
        $staff->assignRole(Role::findOrCreate('finance'));

        return $staff;
    }

    private function account(): PayoutAccount
    {
        return PayoutAccount::factory()->for($this->organization)->create();
    }

    private function confirm(string $reviewed): Payout
    {
        return $this->payouts->confirmCancellation($this->event, $this->staff(), $reviewed, 'TRX-1', $this->slip());
    }

    private function slip(): UploadedFile
    {
        return UploadedFile::fake()->image('slip.jpg');
    }

    private function reviewed(): string
    {
        $event = $this->event->fresh();

        return $this->payouts->fingerprint($event, app(PayoutCalculator::class)->forEvent($event));
    }

    private function state(): EventPayoutState
    {
        $event = $this->event->fresh();

        return $this->payouts->state($event, app(PayoutCalculator::class)->forEvent($event));
    }

    private function assertListedOnlyUnder(EventPayoutState $expected): void
    {
        $this->assertSame($expected, $this->state());
        $this->assertSame([$expected], array_values(array_filter(EventPayoutState::cases(), fn (EventPayoutState $state) => EventPayouts::events($state)->whereKey($this->event->id)->exists())));
    }

    private function member(OrganizationRole $role): User
    {
        $user = User::factory()->create();
        $this->organization->members()->attach($user, ['role' => $role]);

        return $user;
    }
}
