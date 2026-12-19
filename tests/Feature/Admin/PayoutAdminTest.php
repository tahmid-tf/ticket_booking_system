<?php

namespace Tests\Feature\Admin;

use App\Enums\LedgerEntryType;
use App\Enums\PayoutStatus;
use App\Filament\Resources\Organizations\Pages\ViewOrganization;
use App\Filament\Resources\Payouts\Pages\ListPayouts;
use App\Filament\Resources\Payouts\Pages\ViewPayout;
use App\Filament\Resources\Payouts\PayoutResource;
use App\Models\AuditEntry;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\User;
use App\Notifications\PayoutPaidNotification;
use App\Support\Payouts\EventPayouts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PayoutAdminTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
    }

    public function test_requests_and_unrequested_events_are_on_their_own_tabs(): void
    {
        $requested = $this->endedEvent(300_000);
        $this->request($requested);
        $waiting = $this->endedEvent(200_000);
        $upcoming = $this->endedEvent(100_000);
        $upcoming->update(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);
        $free = $this->endedEvent(0);
        $this->signInAsStaff('finance');

        Livewire::test(ListPayouts::class)
            ->assertSet('activeTab', 'requested')
            ->assertCanSeeTableRecords([$requested])
            ->assertCanNotSeeTableRecords([$waiting, $upcoming, $free])
            ->assertTableColumnFormattedStateSet('due', '৳3,000', $requested)
            ->set('activeTab', 'not_requested')
            ->assertCanSeeTableRecords([$waiting])
            ->assertCanNotSeeTableRecords([$requested, $upcoming, $free])
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$requested, $waiting])
            ->assertCanNotSeeTableRecords([$upcoming, $free]);

        $this->assertSame('1', PayoutResource::getNavigationBadge());
    }

    public function test_the_review_page_shows_the_calculation_and_hides_the_account_number(): void
    {
        $event = $this->endedEvent(300_000);
        $this->request($event, 'Please hurry');
        $staff = $this->signInAsStaff('finance');

        $page = Livewire::test(ViewPayout::class, ['record' => $event->getRouteKey()])
            ->assertSee('৳3,000.00')
            ->assertSee('Please hurry')
            ->assertSee('bKash ••678')
            ->assertDontSee('+8801712345678');

        $page->call('revealAccount')->assertSee('+8801712345678');
        $this->assertSame($staff->id, Activity::where('description', 'payout_account_viewed')->sole()->causer_id);
    }

    public function test_finance_pays_with_a_transaction_copy(): void
    {
        $event = $this->endedEvent(300_000);
        $this->request($event);
        $staff = $this->signInAsStaff('finance');

        Livewire::test(ViewPayout::class, ['record' => $event->getRouteKey()])
            ->callAction('pay', ['reference' => 'BKASH-77', 'proof' => UploadedFile::fake()->image('slip.jpg'), 'remarks' => 'Thank you'])
            ->assertHasNoActionErrors()
            ->assertNotified('Payment recorded.')
            ->assertActionHidden('pay')
            ->assertActionHidden('reject');

        $payout = Payout::sole();
        $this->assertSame([PayoutStatus::Paid, 300_000, 'BKASH-77', 'Thank you', $staff->id], [$payout->status, $payout->amount, $payout->reference, $payout->remarks, $payout->processed_by]);
        $this->assertSame(0, $event->organization->balance());
        Notification::assertSentTo($event->organization->owner(), PayoutPaidNotification::class);
        $this->assertSame($event->organization_id, AuditEntry::where('description', 'admin.payout.paid')->sole()->organization_id);
        $this->get(route('admin.payouts.proof', $payout->ulid))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('admin.payouts.statement', $payout->ulid))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_finance_pays_an_event_nobody_requested(): void
    {
        $event = $this->endedEvent(300_000);
        $this->signInAsStaff('finance');

        Livewire::test(ViewPayout::class, ['record' => $event->getRouteKey()])
            ->assertActionHidden('reject')
            ->callAction('pay', ['reference' => 'BANK-1', 'proof' => UploadedFile::fake()->image('slip.png')])
            ->assertHasNoActionErrors();

        $this->assertNull(Payout::sole()->requested_by);
        $this->assertSame(PayoutStatus::Paid, Payout::sole()->status);
    }

    public function test_paying_shows_everything_again_before_the_final_button(): void
    {
        $event = $this->endedEvent(300_000);
        $this->signInAsStaff('finance');

        Livewire::test(ViewPayout::class, ['record' => $event->getRouteKey()])
            ->mountAction('pay')
            ->setActionData(['reference' => 'BKASH-77', 'proof' => UploadedFile::fake()->image('slip.jpg')])
            ->assertMountedActionModalSee(['৳3,000.00', $event->organization->name, 'bKash ••678', 'BKASH-77', 'slip.jpg', 'This cannot be undone', 'Yes, record payment']);

        $this->assertSame(0, Payout::count());
    }

    public function test_a_payment_needs_a_reference_and_a_pdf_or_photo(): void
    {
        $event = $this->endedEvent(300_000);
        $this->signInAsStaff('finance');

        Livewire::test(ViewPayout::class, ['record' => $event->getRouteKey()])
            ->callAction('pay', ['reference' => '', 'proof' => null])
            ->assertHasActionErrors(['reference' => 'required', 'proof' => 'required']);
        Livewire::test(ViewPayout::class, ['record' => $event->getRouteKey()])
            ->callAction('pay', ['reference' => 'X1', 'proof' => UploadedFile::fake()->create('slip.exe', 10, 'application/x-msdownload')])
            ->assertHasActionErrors(['proof']);

        $this->assertSame(0, Payout::count());
    }

    public function test_paying_stops_when_money_moved_while_the_page_was_open(): void
    {
        $event = $this->endedEvent(300_000);
        $this->signInAsStaff('finance');
        $page = Livewire::test(ViewPayout::class, ['record' => $event->getRouteKey()]);

        LedgerEntry::record($event->organization, LedgerEntryType::Refund, -50_000, ['event_id' => $event->id]);

        $page->callAction('pay', ['reference' => 'X1', 'proof' => UploadedFile::fake()->image('slip.jpg')])->assertSee('৳2,500.00');
        $this->assertSame(0, Payout::count());

        $page->callAction('pay', ['reference' => 'X1', 'proof' => UploadedFile::fake()->image('slip.jpg')]);
        $this->assertSame(250_000, Payout::sole()->amount);
    }

    public function test_finance_rejects_a_request_with_remarks(): void
    {
        $event = $this->endedEvent(300_000);
        $this->request($event);
        $this->signInAsStaff('finance');

        Livewire::test(ViewPayout::class, ['record' => $event->getRouteKey()])
            ->callAction('reject', ['remarks' => ''])->assertHasActionErrors(['remarks' => 'required'])
            ->setActionData(['remarks' => 'Account name does not match.'])->callMountedAction()->assertHasNoActionErrors()
            ->assertActionHidden('reject')
            ->assertActionVisible('pay')
            ->assertSee('this money still belongs to the organizer')
            ->assertSee('Account name does not match.');

        $this->assertSame(PayoutStatus::Rejected, Payout::sole()->status);
        $this->assertSame(300_000, $event->organization->balance());
        Livewire::test(ListPayouts::class)->set('activeTab', 'rejected')->assertCanSeeTableRecords([$event]);
    }

    public function test_support_cannot_open_a_payout(): void
    {
        $event = $this->endedEvent(300_000);
        $this->signInAsStaff('support');

        $this->get(PayoutResource::getUrl('view', ['record' => $event]))->assertForbidden();
    }

    public function test_finance_books_a_ledger_adjustment_with_a_reason(): void
    {
        $organization = Organization::factory()->onboarded()->verified()->create();
        $staff = $this->signInAsStaff('finance');

        Livewire::test(ViewOrganization::class, ['record' => $organization->getRouteKey()])
            ->callAction('adjust', ['direction' => 'debit', 'amount' => '250.75', 'reason' => 'Chargeback on order X1']);

        $entry = LedgerEntry::where('type', LedgerEntryType::Adjustment)->sole();
        $this->assertSame(-25_075, $entry->amount);
        $this->assertSame('Chargeback on order X1', $entry->description);
        $this->assertSame(-25_075, $organization->balance());
        $this->assertSame($staff->id, Activity::where('description', 'ledger_adjusted')->sole()->causer_id);
    }

    public function test_an_adjustment_shows_the_balance_before_and_after(): void
    {
        $organization = Organization::factory()->onboarded()->verified()->create();
        LedgerEntry::record($organization, LedgerEntryType::Adjustment, 100_000);
        $this->signInAsStaff('finance');

        Livewire::test(ViewOrganization::class, ['record' => $organization->getRouteKey()])
            ->mountAction('adjust')
            ->setActionData(['direction' => 'debit', 'amount' => '250.75', 'reason' => 'Chargeback'])
            ->assertMountedActionModalSee(['Take from balance', '৳1,000 → ৳749.25', 'Chargeback']);

        $this->assertSame(100_000, $organization->balance());
    }

    public function test_support_cannot_adjust_the_ledger(): void
    {
        $organization = Organization::factory()->onboarded()->verified()->create();
        $this->signInAsStaff('support');

        Livewire::test(ViewOrganization::class, ['record' => $organization->getRouteKey()])->assertActionHidden('adjust');
    }

    private function endedEvent(int $sales): Event
    {
        $organization = Organization::factory()->verified()->withMember()->create();
        PayoutAccount::factory()->for($organization)->create(['details' => ['wallet_number' => '+8801712345678'], 'display_hint' => 'bKash ••678']);
        $event = Event::factory()->published()->for($organization)->create(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);

        if ($sales > 0) {
            LedgerEntry::record($organization, LedgerEntryType::Sale, $sales, ['event_id' => $event->id]);
        }

        return $event;
    }

    private function request(Event $event, ?string $note = null): Payout
    {
        /** @var User $owner */
        $owner = $event->organization->owner();

        return app(EventPayouts::class)->request($event, $event->organization->payoutAccounts()->sole(), $owner, $note);
    }
}
