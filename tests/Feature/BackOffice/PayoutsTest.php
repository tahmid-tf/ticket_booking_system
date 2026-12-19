<?php

namespace Tests\Feature\BackOffice;

use App\Enums\DiscountType;
use App\Enums\LedgerEntryType;
use App\Enums\OrganizationRole;
use App\Enums\PayoutAccountType;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\PlatformSetting;
use App\Models\PromoCode;
use App\Models\Settlement;
use App\Models\User;
use App\Notifications\PayoutPaidNotification;
use App\Notifications\PayoutRejectedNotification;
use App\Notifications\PayoutRequestedNotification;
use App\Support\Billing\OrganizationFees;
use App\Support\Checkout\Refunds;
use App\Support\Payouts\EventPayouts;
use App\Support\Payouts\PayoutBreakdown;
use App\Support\Payouts\PayoutCalculator;
use App\Support\Payouts\PayoutChecks;
use App\Support\Payouts\PayoutException;
use App\Support\Payouts\PayoutLedger;
use App\Support\Payouts\PayoutWorking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\Feature\Checkout\BuildsCheckouts;
use Tests\TestCase;

class PayoutsTest extends TestCase
{
    use BuildsCheckouts, RefreshDatabase;

    private Organization $organization;

    private Event $event;

    private PayoutAccount $account;

    private User $owner;

    private User $admin;

    private EventPayouts $payouts;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();
        Storage::fake('local');

        $this->event = $this->eventWithFees();
        $this->organization = $this->event->organization;
        $this->organization->update(['kyc_submitted_at' => now()]);
        $this->account = PayoutAccount::factory()->for($this->organization)->create(['details' => ['wallet_number' => '+8801712345678']]);
        $this->owner = $this->member(OrganizationRole::Owner);
        $this->admin = User::factory()->withTwoFactor()->create();
        $this->admin->assignRole(Role::findOrCreate('finance'));
        $this->payouts = app(EventPayouts::class);
    }

    /**
     * Two ৳500 tickets: the buyer pays 500 + 50 service + 12.50 gateway = 562.50,
     * rounded up to ৳563 each. VAT is 15% of the ৳101 service charge.
     */
    public function test_the_payout_of_a_real_sale_is_worked_out_line_by_line(): void
    {
        $this->buyThroughSandbox($this->event, 2);

        $breakdown = $this->breakdown();

        $this->assertSame(1, $breakdown->orders);
        $this->assertSame(2, $breakdown->tickets);
        $this->assertSame(112_600, $breakdown->collected);
        $this->assertSame(10_100, $breakdown->serviceCharge);
        $this->assertSame(2_500, $breakdown->gatewayFee);
        $this->assertSame(100_000, $breakdown->sales);
        $this->assertSame(1_515, $breakdown->vat);
        $this->assertSame(98_485, $breakdown->payable());
        $this->assertTrue($breakdown->addsUp());
        $this->assertSame($this->organization->balance(), $breakdown->payable());
        $this->assertAllChecksPass($breakdown);
    }

    /**
     * A second buyer uses 20% off: 400 + 50 + 10 = ৳460, VAT ৳7.50.
     */
    public function test_promo_discounts_come_off_the_payout(): void
    {
        $this->buyThroughSandbox($this->event, 2);
        $this->buyWithPromo();

        $breakdown = $this->breakdown();

        $this->assertSame(158_600, $breakdown->collected);
        $this->assertSame(150_000, $breakdown->faceValue);
        $this->assertSame(10_000, $breakdown->discounts);
        $this->assertSame(140_000, $breakdown->sales);
        $this->assertSame(137_735, $breakdown->payable());
        $this->assertSame([[2, 0, 100_000], [1, 10_000, 40_000]], array_map(fn (array $line) => [$line['quantity'], $line['discount'], $line['total']], $breakdown->lines));
        $this->assertTrue($breakdown->addsUp());
        $this->assertAllChecksPass($breakdown);
    }

    public function test_a_refunded_order_leaves_nothing_behind_and_a_partial_refund_is_deducted(): void
    {
        $refunded = $this->buyThroughSandbox($this->event, 2);
        $kept = $this->buyThroughSandbox($this->event, 1);
        app(Refunds::class)->refundOrder($refunded, 'Cannot attend');
        app(Refunds::class)->refundOrder($kept, 'Goodwill', amount: 10_000);

        $breakdown = $this->breakdown();

        // One ticket sold for 500, less VAT 7.58 (15% of 50.50) and the 100 given back.
        $this->assertSame(98_485 + 10_000, $breakdown->refunds);
        $this->assertSame(50_000 - 758 - 10_000, $breakdown->payable());
        $this->assertTrue($breakdown->addsUp());
    }

    public function test_fees_the_organizer_absorbs_are_deducted(): void
    {
        $this->event->update(['fee_mode' => 'absorb']);
        $this->buyThroughSandbox($this->event, 2);

        $breakdown = $this->breakdown();

        $this->assertSame(100_000, $breakdown->collected);
        $this->assertSame(10_000, $breakdown->absorbedServiceCharge);
        $this->assertSame(2_500, $breakdown->absorbedGatewayFee);
        $this->assertSame(100_000 - 10_000 - 2_500 - 1_500, $breakdown->payable());
        $this->assertTrue($breakdown->addsUp());
        $this->assertAllChecksPass($breakdown);
    }

    public function test_every_amount_comes_with_the_sum_behind_it(): void
    {
        $this->buyThroughSandbox($this->event, 2);

        $this->assertSame([
            ['৳500 × 2 tickets = ৳1,000'],
            ['৳50 × 2 tickets = ৳100', 'Rounding ticket prices up to whole taka = ৳1'],
            ['৳12.50 (2.5% of ৳500) × 2 tickets = ৳25'],
            ['৳1,000 + ৳101 + ৳25 = ৳1,126'],
            ['৳101 service charge × 15% = ৳15.15'],
            ['৳1,000 − ৳15.15 = ৳984.85'],
        ], $this->formulas());
    }

    public function test_the_sums_cover_promo_codes_and_vat_rounded_on_each_order(): void
    {
        foreach (range(1, 3) as $buyer) {
            $this->flushSession();
            $this->buyThroughSandbox($this->event, 1);
        }
        $this->buyWithPromo();

        $formulas = $this->formulas();

        // 3 × ৳7.58 + ৳7.50 = ৳30.24, while 15% of ৳201.50 is ৳30.23.
        $this->assertContains(['(৳500 − ৳100) × 1 ticket = ৳400'], $formulas);
        $this->assertContains(['৳12.50 (2.5% of ৳500) × 3 tickets = ৳37.50', '৳10 (2.5% of ৳400) × 1 ticket = ৳10'], $formulas);
        $this->assertContains(['৳201.50 service charge × 15% = ৳30.23', 'Rounding on each order = ৳0.01'], $formulas);
        $this->assertContains(['৳1,900 − ৳30.24 = ৳1,869.76'], $formulas);
    }

    public function test_fees_the_organizer_absorbs_show_their_sums_as_deductions(): void
    {
        $this->event->update(['fee_mode' => 'absorb']);
        $this->buyThroughSandbox($this->event, 2);

        $this->assertSame([
            ['৳500 × 2 tickets = ৳1,000'],
            ['৳50 × 2 tickets = ৳100'],
            ['৳12.50 (2.5% of ৳500) × 2 tickets = ৳25'],
            ['৳100 service charge × 15% = ৳15'],
            ['৳1,000 − ৳100 − ৳25 − ৳15 = ৳860'],
        ], $this->formulas());
    }

    public function test_an_order_without_a_fee_record_shows_amounts_without_a_made_up_sum(): void
    {
        $this->buyThroughSandbox($this->event, 2);
        DB::table('orders')->update(['fee_snapshot' => '[]']);

        $this->assertSame([['৳500 × 2 tickets = ৳1,000'], ['৳1,000 + ৳101 + ৳25 = ৳1,126'], ['৳1,000 − ৳15.15 = ৳984.85']], $this->formulas());
    }

    /**
     * Two ৳500 tickets sold with VAT (৳15.15), then two more after VAT was turned off.
     */
    public function test_vat_turned_off_between_sales_is_taken_only_from_the_earlier_ones(): void
    {
        $this->buyThroughSandbox($this->event, 2);
        PlatformSetting::put(PlatformSetting::VAT_ENABLED, false);
        $this->flushSession();
        $this->buyThroughSandbox($this->event, 2);

        $breakdown = $this->breakdown();

        $this->assertSame([200_000, 1_515, 198_485], [$breakdown->sales, $breakdown->vat, $breakdown->payable()]);
        $this->assertTrue($breakdown->addsUp());
        $this->assertSame($this->organization->balance(), $breakdown->payable());
        $this->assertAllChecksPass($breakdown);
    }

    public function test_a_payout_without_vat_pays_the_full_ticket_sales(): void
    {
        PlatformSetting::put(PlatformSetting::VAT_ENABLED, false);
        $this->endedSale();

        $payout = $this->pay();

        $this->assertSame(100_000, $payout->amount);
        $this->assertSame([0, 100_000], [Settlement::sole()->vat, Settlement::sole()->net]);
        $this->assertSame(0, $this->organization->balance());
        $this->assertStringStartsWith('%PDF', $this->actingAs($this->owner)->get(route('organizer.settlements.statement', Settlement::sole()->ulid))->assertOk()->getContent());
    }

    public function test_the_calculation_downloads_as_a_pdf_before_payment(): void
    {
        $this->endedSale();
        $url = route('organizer.payouts.calculation', $this->event->ulid);

        $response = $this->actingAs($this->owner)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $this->actingAs($this->member(OrganizationRole::Manager))->get($url)->assertForbidden();
        $stranger = Organization::factory()->onboarded()->verified()->create();
        $other = User::factory()->create();
        $stranger->members()->attach($other, ['role' => OrganizationRole::Owner]);
        $this->actingAs($other)->get($url)->assertNotFound();

        $this->actingAs($this->admin)->get(route('admin.payouts.calculation', $this->event->ulid))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->pay();
        $this->actingAs($this->owner)->get($url)->assertNotFound();
    }

    public function test_the_owner_requests_the_payout_once_the_event_has_ended(): void
    {
        $this->endedSale();

        $this->actingAs($this->owner)->post(route('organizer.payouts.store', $this->event->ulid), ['note' => 'Please send before Sunday.'])->assertSessionHasNoErrors();

        $payout = Payout::sole();
        $this->assertSame(98_485, $payout->amount);
        $this->assertSame(PayoutStatus::Pending, $payout->status);
        $this->assertSame($this->owner->id, $payout->requested_by);
        $this->assertSame($this->account->id, $payout->payout_account_id);
        $this->assertSame('Please send before Sunday.', $payout->request_note);
        Notification::assertSentTo($this->admin, PayoutRequestedNotification::class);

        $this->get(route('organizer.payouts.index'))->assertInertia(fn (Assert $page) => $page
            ->where('events.data.0.state', 'requested')
            ->where('events.data.0.can_request', false)
            ->where('events.data.0.breakdown.payable', 98_485)
            ->where('summary', ['balance' => 98_485, 'held' => 0, 'in_payout' => 98_485, 'available' => 0, 'paid' => 0]));
    }

    public function test_money_is_held_until_the_event_ends(): void
    {
        $this->buyThroughSandbox($this->event, 2);

        $this->assertSame(['balance' => 98_485, 'held' => 98_485, 'in_payout' => 0, 'available' => 0], app(PayoutLedger::class)->summary($this->organization));
        $this->actingAs($this->owner)->post(route('organizer.payouts.store', $this->event->ulid))->assertSessionHasErrors('payout');
        $this->get(route('organizer.payouts.index'))->assertInertia(fn (Assert $page) => $page->has('events.data', 0));
        $this->assertSame(0, Payout::count());
    }

    public function test_an_event_without_an_end_time_runs_until_the_end_of_its_day(): void
    {
        $this->buyThroughSandbox($this->event, 1);
        $this->travelTo(now(config('brand.display_timezone'))->setTime(22, 0));
        $this->event->update(['starts_at' => now()->subHours(3), 'ends_at' => null]);

        $this->assertFalse(Event::whereKey($this->event->id)->payable()->exists());
        $this->assertFalse($this->event->fresh()->isPayable());

        $this->travel(3)->hours();
        $this->assertTrue(Event::whereKey($this->event->id)->payable()->exists());
        $this->assertTrue($this->event->fresh()->isPayable());
    }

    public function test_a_second_request_waits_for_the_first(): void
    {
        $this->endedSale();
        $this->actingAs($this->owner)->post(route('organizer.payouts.store', $this->event->ulid))->assertSessionHasNoErrors();
        $this->post(route('organizer.payouts.store', $this->event->ulid))->assertSessionHasErrors('payout');

        $this->assertSame(1, Payout::count());
    }

    public function test_requests_need_a_verified_organization_and_an_account(): void
    {
        $this->endedSale();
        $this->account->delete();
        $this->actingAs($this->owner)->post(route('organizer.payouts.store', $this->event->ulid))->assertSessionHasErrors('payout');

        $this->account->restore();
        $this->organization->update(['kyc_status' => 'pending']);
        $this->post(route('organizer.payouts.store', $this->event->ulid))->assertSessionHasErrors('payout');

        $this->assertSame(0, Payout::count());
    }

    public function test_only_owners_and_finance_of_this_organization_request_payouts(): void
    {
        $this->endedSale();

        $this->actingAs($this->member(OrganizationRole::Manager))->post(route('organizer.payouts.store', $this->event->ulid))->assertForbidden();
        $this->get(route('organizer.payouts.index'))->assertForbidden();

        $stranger = Organization::factory()->onboarded()->verified()->create();
        $other = User::factory()->create();
        $stranger->members()->attach($other, ['role' => OrganizationRole::Owner]);
        $this->actingAs($other)->post(route('organizer.payouts.store', $this->event->ulid))->assertNotFound();

        $this->assertSame(0, Payout::count());
    }

    public function test_paying_settles_the_event_and_sends_the_transaction_copy(): void
    {
        $this->endedSale();
        $request = $this->payouts->request($this->event, $this->account, $this->owner);

        $payout = $this->pay(remarks: 'Sent today.');

        $this->assertTrue($payout->is($request));
        $this->assertSame(PayoutStatus::Paid, $payout->status);
        $this->assertSame(98_485, $payout->amount);
        $this->assertSame(0, $this->organization->balance());
        $this->assertSame(-98_485, LedgerEntry::where('type', LedgerEntryType::Payout)->sole()->amount);
        $settlement = Settlement::sole();
        $this->assertSame([100_000, 1_515, 98_485, SettlementStatus::Paid], [$settlement->gross, $settlement->vat, $settlement->net, $settlement->status]);
        $this->assertNotNull($this->account->fresh()->verified_at);
        Storage::disk('local')->assertExists($payout->proof()->getPathRelativeToRoot());
        Notification::assertSentTo($this->owner, PayoutPaidNotification::class, fn (PayoutPaidNotification $notification) => count($notification->toMail($this->owner)->attachments) === 1);

        $this->actingAs($this->owner)->get(route('organizer.payouts.index'))->assertInertia(fn (Assert $page) => $page
            ->where('events.data.0.state', 'paid')
            ->where('events.data.0.breakdown', null)
            ->where('events.data.0.payouts.0.account', 'bKash 01712345678')
            ->where('events.data.0.payouts.0.reference', 'TRX-77')
            ->where('events.data.0.payouts.0.remarks', 'Sent today.')
            ->where('events.data.0.payouts.0.has_proof', true)
            ->where('summary.paid', 98_485));
        $this->get(route('organizer.payouts.proof', $payout->ulid))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $this->get(route('organizer.settlements.statement', $settlement->ulid))->assertOk()->getContent());
    }

    public function test_an_admin_pays_without_a_request(): void
    {
        $this->endedSale();

        $payout = $this->pay(remarks: 'You had not asked yet, so we sent it.');

        $this->assertNull($payout->requested_by);
        $this->assertSame($this->account->id, $payout->payout_account_id);
        $this->assertSame(0, $this->organization->balance());
    }

    public function test_an_event_is_never_paid_twice(): void
    {
        $this->endedSale();
        $reviewed = $this->reviewed();
        $this->pay();

        try {
            $this->payouts->pay($this->event, $this->admin, $reviewed, 'TRX-78', $this->transactionCopy());
            $this->fail('The second payment was accepted.');
        } catch (PayoutException) {
            $this->assertSame(1, Payout::count());
            $this->assertSame(1, LedgerEntry::where('type', LedgerEntryType::Payout)->count());
            $this->assertSame(0, $this->organization->balance());
        }
    }

    public function test_paying_is_refused_when_the_figures_changed_during_the_review(): void
    {
        $this->endedSale();
        $reviewed = $this->reviewed();
        app(Refunds::class)->refundOrder(Order::sole(), 'Goodwill', amount: 5_000);

        $this->assertThrows(fn () => $this->payouts->pay($this->event, $this->admin, $reviewed, 'TRX', $this->transactionCopy()), PayoutException::class);

        $this->assertSame(0, Payout::count());
        $this->assertSame(0, Settlement::count());
        $this->assertSame(93_485, $this->pay()->amount);
    }

    public function test_paying_is_refused_when_the_account_changed_during_the_review(): void
    {
        $this->endedSale();
        $this->payouts->request($this->event, $this->account, $this->owner);
        $reviewed = $this->reviewed();

        $this->actingAs($this->owner)->post(route('organizer.payouts.account.store'), ['type' => 'nagad', 'account_name' => 'New name', 'wallet_number' => '01811111111'])->assertSessionHasNoErrors();

        $this->assertThrows(fn () => $this->payouts->pay($this->event, $this->admin, $reviewed, 'TRX', $this->transactionCopy()), PayoutException::class);
        $this->assertSame('Nagad ••111', Payout::sole()->account->display_hint, 'The waiting request follows the new account.');
    }

    public function test_a_rejected_request_shows_the_remarks_and_can_be_sent_again(): void
    {
        $this->endedSale();
        $request = $this->payouts->request($this->event, $this->account, $this->owner);

        $this->payouts->reject($request, $this->admin, 'The account name does not match your trade licence.');

        $this->assertSame(98_485, $this->organization->balance());
        Notification::assertSentTo($this->owner, PayoutRejectedNotification::class);
        $this->actingAs($this->owner)->get(route('organizer.payouts.index'))->assertInertia(fn (Assert $page) => $page
            ->where('events.data.0.state', 'rejected')
            ->where('events.data.0.can_request', true)
            ->where('events.data.0.payouts.0.remarks', 'The account name does not match your trade licence.'));

        $this->post(route('organizer.payouts.store', $this->event->ulid))->assertSessionHasNoErrors();
        $this->assertSame(1, Payout::open()->count());
        $this->assertThrows(fn () => $this->payouts->reject($request, $this->admin, 'Again'), PayoutException::class);
    }

    public function test_a_refund_after_the_payout_comes_out_of_the_next_events_payout(): void
    {
        $this->endedSale();
        $this->pay();
        app(Refunds::class)->refundOrder(Order::sole(), 'Goodwill', amount: 20_000);

        $next = $this->eventWithFees($this->organization);
        $this->buyThroughSandbox($next, 2);
        $this->end($next);
        $breakdown = app(PayoutCalculator::class)->forEvent($next->fresh());

        $this->assertSame(98_485, $breakdown->net);
        $this->assertSame(-20_000, $breakdown->carriedOver);

        $paid = $this->pay($next);
        $this->assertSame(78_485, $paid->amount);
        $this->assertSame(0, $this->organization->balance());
        $this->assertSame(-20_000, app(PayoutCalculator::class)->forSettlement($paid->settlement)->carriedOver);
    }

    public function test_a_finance_adjustment_joins_the_next_payout(): void
    {
        $this->endedSale();
        app(PayoutLedger::class)->adjust($this->organization, 1_500, 'Goodwill credit', $this->admin);

        $this->assertSame(1_500, $this->breakdown()->carriedOver);
        $this->assertSame(99_985, $this->pay()->amount);
        $this->assertSame(0, $this->organization->balance());
    }

    public function test_another_events_money_is_never_mixed_in(): void
    {
        $this->endedSale();
        $upcoming = $this->eventWithFees($this->organization);
        $this->buyThroughSandbox($upcoming, 1);

        $this->assertSame(0, $this->breakdown()->carriedOver);
        $this->assertSame(98_485, $this->pay()->amount);
        $this->assertSame(50_000 - 758, $this->organization->balance());
        $this->assertSame(0, app(PayoutLedger::class)->available($this->organization));
    }

    public function test_a_sale_confirmed_after_the_payout_can_be_paid_separately(): void
    {
        $late = $this->startSandboxPayment($this->event, 1);
        $this->flushSession();
        $this->buyThroughSandbox($this->event, 2);
        $this->end($this->event);
        $this->pay();

        $this->completeSandboxPayment($late);

        $this->assertSame(50_000 - 758, $this->breakdown()->net);
        $this->assertSame(50_000 - 758, $this->pay()->amount);
        $this->assertSame(2, Settlement::count());
        $this->assertSame(0, $this->organization->balance());
    }

    public function test_the_checks_notice_an_order_missing_from_the_ledger(): void
    {
        $this->endedSale();
        DB::table('orders')->update(['organizer_net' => 98_000]);

        $checks = collect(app(PayoutChecks::class)->for($this->event, $this->breakdown(), $this->account));

        $this->assertSame(['Every paid order is on the ledger'], $checks->where('ok', false)->pluck('label')->all());
    }

    public function test_payout_paperwork_stays_inside_the_organization(): void
    {
        $this->endedSale();
        $payout = $this->pay();

        $this->actingAs($this->member(OrganizationRole::Manager))->get(route('organizer.payouts.proof', $payout->ulid))->assertForbidden();

        $stranger = Organization::factory()->onboarded()->verified()->create();
        $other = User::factory()->withTwoFactor()->create();
        $stranger->members()->attach($other, ['role' => OrganizationRole::Owner]);
        $this->actingAs($other)->get(route('organizer.payouts.proof', $payout->ulid))->assertNotFound();
        $this->get(route('organizer.settlements.statement', $payout->settlement->ulid))->assertNotFound();
        $this->get(route('admin.payouts.proof', $payout->ulid))->assertForbidden();
    }

    public function test_the_owner_saves_bank_details_encrypted_with_a_masked_hint(): void
    {
        $this->actingAs($this->owner)->post(route('organizer.payouts.account.store'), [
            'type' => 'bank',
            'account_name' => 'Nightjar Live Entertainment Ltd.',
            'bank_name' => 'City Bank',
            'branch' => 'Gulshan',
            'account_number' => '1234567890123',
            'routing_number' => '225261732',
        ])->assertSessionHasNoErrors();

        $account = $this->organization->payoutAccounts()->where('is_default', true)->sole();
        $this->assertSame(PayoutAccountType::Bank, $account->type);
        $this->assertSame('City Bank ••0123', $account->display_hint);
        $this->assertSame('1234567890123', $account->details['account_number']);
        $this->assertStringNotContainsString('1234567890123', DB::table('payout_accounts')->where('id', $account->id)->value('details'));
        $this->get(route('organizer.payouts.index'))->assertInertia(fn (Assert $page) => $page
            ->where('account.label', 'City Bank 1234567890123')
            ->where('account.details', [
                ['label' => 'Account type', 'value' => 'Bank account'],
                ['label' => 'Account holder name', 'value' => 'Nightjar Live Entertainment Ltd.'],
                ['label' => 'Bank name', 'value' => 'City Bank'],
                ['label' => 'Branch', 'value' => 'Gulshan'],
                ['label' => 'Account number', 'value' => '1234567890123'],
                ['label' => 'Routing number', 'value' => '225261732'],
            ]));
    }

    public function test_wallet_accounts_require_a_valid_wallet_number(): void
    {
        $this->actingAs($this->owner)->post(route('organizer.payouts.account.store'), [
            'type' => 'bkash',
            'account_name' => 'Nightjar Live',
            'wallet_number' => '12345',
        ])->assertSessionHasErrors('wallet_number');
    }

    public function test_scanners_cannot_change_the_payout_account(): void
    {
        $this->actingAs($this->member(OrganizationRole::Scanner))->post(route('organizer.payouts.account.store'), [
            'type' => 'bkash',
            'account_name' => 'Someone',
            'wallet_number' => '01712345678',
        ])->assertForbidden();
    }

    /**
     * On sale with the platform's default fees (৳50 + 2.5%) and 15% VAT on them.
     */
    private function eventWithFees(?Organization $organization = null): Event
    {
        $event = $this->onSaleEvent();

        if ($organization !== null) {
            $event->update(['organization_id' => $organization->id]);
        }

        $event->update(['fee_snapshot' => [...OrganizationFees::snapshot($event->fresh()->organization), 'plan' => 'starter', 'vat_bps' => 1500]]);

        return $event->fresh();
    }

    private function endedSale(): void
    {
        $this->buyThroughSandbox($this->event, 2);
        $this->end($this->event);
    }

    private function end(Event $event): void
    {
        $event->update(['starts_at' => now()->subHours(5), 'ends_at' => now()->subHour()]);
    }

    private function buyWithPromo(): void
    {
        PromoCode::create(['event_id' => $this->event->id, 'code' => 'EID20', 'discount_type' => DiscountType::Percent, 'discount_value' => 2000, 'is_active' => true]);
        $this->flushSession();
        $this->holdTickets($this->event, [$this->event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->post(route('checkout.promo', $order), ['code' => 'eid20'])->assertSessionHasNoErrors();
        $this->fillDetails($order, ['phone' => '01811111111']);
        $this->post(route('checkout.pay', $order), ['gateway' => 'bkash']);
        $this->completeSandboxPayment($order->payments()->latest('id')->firstOrFail());
    }

    private function breakdown(): PayoutBreakdown
    {
        return app(PayoutCalculator::class)->forEvent($this->event->fresh());
    }

    /**
     * The sums shown for the event's payout, for every row that has one.
     *
     * @return list<list<string>>
     */
    private function formulas(): array
    {
        return collect((new PayoutWorking)->sections($this->breakdown(), forOrganizer: true))
            ->flatMap(fn (array $section) => array_column($section['rows'], 'formulas'))
            ->filter()->values()->all();
    }

    private function reviewed(?Event $event = null): string
    {
        $event = ($event ?? $this->event)->fresh();

        return $this->payouts->fingerprint($event, app(PayoutCalculator::class)->forEvent($event));
    }

    private function pay(?Event $event = null, ?string $remarks = null): Payout
    {
        return $this->payouts->pay($event ?? $this->event, $this->admin, $this->reviewed($event), 'TRX-77', $this->transactionCopy(), $remarks);
    }

    private function transactionCopy(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('slip.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    private function assertAllChecksPass(PayoutBreakdown $breakdown): void
    {
        $this->assertSame([], collect(app(PayoutChecks::class)->for($this->event->fresh(), $breakdown, $this->account))->where('ok', false)->pluck('label')->all());
    }

    private function member(OrganizationRole $role): User
    {
        $user = User::factory()->create();
        $this->organization->members()->attach($user, ['role' => $role]);

        return $user;
    }
}
