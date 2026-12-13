<?php

namespace Tests\Feature\BackOffice;

use App\Enums\LedgerEntryType;
use App\Enums\OrganizationRole;
use App\Enums\PayoutAccountType;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\Settlement;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Payouts\PayoutException;
use App\Support\Payouts\PayoutLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PayoutsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Event $event;

    private PayoutAccount $account;

    private PayoutLedger $ledger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->onboarded()->verified()->create();
        $this->account = $this->organization->payoutAccounts()->sole();
        $this->account->update(['verified_at' => now()]);
        $this->event = Event::factory()->published()->for($this->organization)->create(['starts_at' => now()->subDays(10), 'ends_at' => now()->subDays(10)]);
        $this->ledger = app(PayoutLedger::class);
    }

    public function test_a_settlement_adds_up_the_events_ledger_and_queues_the_payout(): void
    {
        $this->sale(gross: 1_000_000, platformFee: 60_000, gatewayFee: 15_000, vat: 9_000);
        $this->book(LedgerEntryType::Refund, -100_000);

        $settlement = $this->ledger->settle($this->event);

        $this->assertSame(1_000_000, $settlement->gross);
        $this->assertSame(60_000, $settlement->platform_fee);
        $this->assertSame(15_000, $settlement->gateway_fee);
        $this->assertSame(9_000, $settlement->vat);
        $this->assertSame(100_000, $settlement->refunds);
        $this->assertSame(816_000, $settlement->net);
        $this->assertSame(816_000, $settlement->payouts()->sole()->amount);
        $this->assertSame($this->account->id, $settlement->payouts()->sole()->payout_account_id);
    }

    public function test_a_refund_after_settling_lands_in_a_follow_up_settlement(): void
    {
        $this->sale(gross: 500_000);
        $first = $this->ledger->settle($this->event);
        $this->book(LedgerEntryType::Refund, -50_000);

        $second = $this->ledger->settle($this->event);

        $this->assertSame(500_000, $first->net);
        $this->assertSame(-50_000, $second->net);
        $this->assertSame(0, $second->payouts()->count());
        $this->assertNull($this->ledger->settle($this->event));
    }

    public function test_events_are_due_only_after_the_plans_payout_delay(): void
    {
        $this->sale(gross: 500_000);
        $recent = Event::factory()->published()->for($this->organization)->create(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)]);
        LedgerEntry::record($this->organization, LedgerEntryType::Sale, 200_000, ['event_id' => $recent->id]);

        $this->artisan('settlements:create')->assertSuccessful();

        $this->assertSame([$this->event->id], Settlement::pluck('event_id')->all());
    }

    public function test_money_from_unsettled_events_is_held(): void
    {
        $this->sale(gross: 500_000);

        $this->assertSame(['balance' => 500_000, 'held' => 500_000, 'in_payout' => 0, 'available' => 0], $this->ledger->summary($this->organization));
    }

    public function test_weekly_payout_plans_hold_only_a_reserve(): void
    {
        $plan = Plan::factory()->create(['features' => ['weekly_payouts' => true]]);
        Subscription::factory()->for($this->organization)->for($plan)->create(['current_period_start' => now()->addMinute()]);
        $this->sale(gross: 500_000);

        $this->assertSame(['balance' => 500_000, 'held' => 100_000, 'in_payout' => 0, 'available' => 400_000], $this->ledger->summary($this->organization->fresh()));
    }

    public function test_the_owner_requests_a_payout_of_the_available_balance(): void
    {
        $this->settledBalance(300_000);
        $owner = $this->member(OrganizationRole::Owner);

        $this->actingAs($owner)->post(route('organizer.payouts.store'), ['payout_account_id' => $this->account->id, 'amount' => '1000.50'])->assertSessionHasNoErrors();

        $payout = Payout::whereNull('settlement_id')->sole();
        $this->assertSame(100_050, $payout->amount);
        $this->assertSame($owner->id, $payout->requested_by);
        $this->assertSame(PayoutStatus::Pending, $payout->status);
    }

    public function test_a_payout_request_above_the_available_balance_is_refused(): void
    {
        $this->settledBalance(60_000);

        $this->actingAs($this->member(OrganizationRole::Owner))
            ->post(route('organizer.payouts.store'), ['payout_account_id' => $this->account->id, 'amount' => '700'])
            ->assertSessionHasErrors('amount');
    }

    public function test_a_payout_to_an_unverified_account_is_refused(): void
    {
        $this->settledBalance(300_000);
        $this->account->update(['verified_at' => null]);

        $this->expectException(PayoutException::class);
        $this->ledger->request($this->organization, $this->account, 100_000, $this->member(OrganizationRole::Owner));
    }

    public function test_only_one_payout_request_can_be_open_at_a_time(): void
    {
        $this->settledBalance(300_000);
        $owner = $this->member(OrganizationRole::Owner);
        $this->ledger->request($this->organization, $this->account, 100_000, $owner);

        $this->expectException(PayoutException::class);
        $this->ledger->request($this->organization, $this->account, 100_000, $owner);
    }

    public function test_the_owner_saves_bank_details_encrypted_with_a_masked_hint(): void
    {
        $owner = $this->member(OrganizationRole::Owner);

        $this->actingAs($owner)->post(route('organizer.payouts.account.store'), [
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
        $this->assertNull($account->verified_at);
        $this->assertStringNotContainsString('1234567890123', DB::table('payout_accounts')->where('id', $account->id)->value('details'));
        $this->get(route('organizer.payouts.index'))->assertInertia(fn (Assert $page) => $page
            ->where('defaultAccount.display_hint', 'City Bank ••0123')
            ->where('defaultAccount.verified', false)
        );
    }

    public function test_wallet_accounts_require_a_valid_wallet_number(): void
    {
        $this->actingAs($this->member(OrganizationRole::Owner))->post(route('organizer.payouts.account.store'), [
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

    public function test_managers_cannot_see_or_request_payouts(): void
    {
        $manager = $this->member(OrganizationRole::Manager);

        $this->actingAs($manager)->get(route('organizer.payouts.index'))->assertForbidden();
        $this->actingAs($manager)->post(route('organizer.payouts.store'), ['payout_account_id' => $this->account->id, 'amount' => '500'])->assertForbidden();
    }

    public function test_a_settlement_payout_needs_approval_before_it_is_paid(): void
    {
        $this->sale(gross: 500_000);
        $payout = $this->ledger->settle($this->event)->payouts()->sole();

        $this->expectException(PayoutException::class);
        $this->ledger->markPaid($payout, 'TRX1', User::factory()->create());
    }

    public function test_paying_a_payout_books_it_and_closes_the_settlement(): void
    {
        $this->sale(gross: 500_000);
        $settlement = $this->ledger->settle($this->event);
        $settlement->update(['status' => SettlementStatus::Approved]);

        $this->ledger->markPaid($settlement->payouts()->sole(), 'BKASH-TRX-77', User::factory()->create());

        $this->assertSame(0, $this->organization->balance());
        $this->assertSame(-500_000, LedgerEntry::where('type', LedgerEntryType::Payout)->sole()->amount);
        $this->assertSame(SettlementStatus::Paid, $settlement->fresh()->status);
        $this->assertSame('BKASH-TRX-77', $settlement->payouts()->sole()->reference);
    }

    public function test_a_failed_payout_makes_the_money_available_again(): void
    {
        $this->sale(gross: 500_000);
        $payout = $this->ledger->settle($this->event)->payouts()->sole();

        $this->ledger->markFailed($payout, 'Wrong account number', User::factory()->create());

        $this->assertSame(500_000, $this->ledger->available($this->organization));
    }

    public function test_the_statement_pdf_downloads_for_the_owner(): void
    {
        $this->sale(gross: 500_000, platformFee: 30_000, vat: 4_500);
        $settlement = $this->ledger->settle($this->event);

        $response = $this->actingAs($this->member(OrganizationRole::Owner))->get(route('organizer.settlements.statement', $settlement->ulid));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_another_organizations_statement_is_not_found(): void
    {
        $other = Organization::factory()->create();
        $settlement = Settlement::create(['organization_id' => $other->id, 'period_start' => now(), 'period_end' => now(), 'gross' => 0, 'platform_fee' => 0, 'gateway_fee' => 0, 'vat' => 0, 'addons' => 0, 'refunds' => 0, 'net' => 0]);

        $this->actingAs($this->member(OrganizationRole::Owner))->get(route('organizer.settlements.statement', $settlement->ulid))->assertNotFound();
    }

    private function sale(int $gross, int $platformFee = 0, int $gatewayFee = 0, int $vat = 0): void
    {
        $this->book(LedgerEntryType::Sale, $gross);
        $platformFee > 0 && $this->book(LedgerEntryType::PlatformFee, -$platformFee);
        $gatewayFee > 0 && $this->book(LedgerEntryType::GatewayFee, -$gatewayFee);
        $vat > 0 && $this->book(LedgerEntryType::Vat, -$vat);
    }

    private function book(LedgerEntryType $type, int $amount): void
    {
        LedgerEntry::record($this->organization, $type, $amount, ['event_id' => $this->event->id]);
    }

    /**
     * Sales from an event that settled with no payout account, so the money is free to request.
     */
    private function settledBalance(int $amount): void
    {
        $this->account->update(['verified_at' => null]);
        $this->sale(gross: $amount);
        $this->ledger->settle($this->event);
        $this->account->update(['verified_at' => now()]);
    }

    private function member(OrganizationRole $role): User
    {
        $user = User::factory()->create();
        $this->organization->members()->attach($user, ['role' => $role]);

        return $user;
    }
}
