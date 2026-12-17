<?php

namespace Tests\Feature\Admin;

use App\Enums\LedgerEntryType;
use App\Enums\PayoutAccountType;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Filament\Resources\Organizations\Pages\ViewOrganization;
use App\Filament\Resources\Payouts\Pages\ListPayouts;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\Settlement;
use App\Support\Payouts\PayoutTransferExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PayoutAdminTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.admin_money' => true]);
    }

    public function test_the_transfer_export_lists_ready_payouts_and_moves_them_to_processing(): void
    {
        $bank = $this->account(PayoutAccountType::Bank, ['bank_name' => 'City Bank', 'branch' => 'Gulshan', 'account_number' => '1234567890', 'routing_number' => '225261732'], 'Nightjar Live');
        $bkash = $this->account(PayoutAccountType::Bkash, ['wallet_number' => '01711111111'], '=cmd|calc');
        $ready = $this->payout($bank, 150_050, SettlementStatus::Approved);
        $requested = $this->payout($bkash, 60_000, null);
        $waitingForApproval = $this->payout($bank, 99_000, SettlementStatus::Pending);
        $staff = $this->signInAsStaff('finance');

        $csv = app(PayoutTransferExport::class)->export($staff);

        $this->assertStringContainsString("{$ready->ulid},\"Nightjar Live\",bank,\"Nightjar Live\",\"City Bank\",Gulshan,1234567890,225261732,,1500.50", $csv);
        $this->assertStringContainsString("{$requested->ulid},", $csv);
        $this->assertStringContainsString("'=cmd|calc", $csv);
        $this->assertStringNotContainsString($waitingForApproval->ulid, $csv);
        $this->assertSame(PayoutStatus::Processing, $ready->fresh()->status);
        $this->assertSame(PayoutStatus::Pending, $waitingForApproval->fresh()->status);
        $this->assertSame([$ready->id, $requested->id], Activity::where('description', 'payouts_exported')->sole()->properties['payout_ids']);
        $this->assertNull(app(PayoutTransferExport::class)->export($staff));
    }

    public function test_finance_downloads_the_export_from_the_payouts_page(): void
    {
        $this->payout($this->account(PayoutAccountType::Bkash, ['wallet_number' => '01711111111']), 60_000, null);
        $this->signInAsStaff('finance');

        Livewire::test(ListPayouts::class)->callAction('export')->assertFileDownloaded();

        $this->assertSame(PayoutStatus::Processing, Payout::sole()->status);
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

    public function test_support_cannot_adjust_the_ledger(): void
    {
        $organization = Organization::factory()->onboarded()->verified()->create();
        $this->signInAsStaff('support');

        Livewire::test(ViewOrganization::class, ['record' => $organization->getRouteKey()])->assertActionHidden('adjust');
    }

    /**
     * @param  array<string, string>  $details
     */
    private function account(PayoutAccountType $type, array $details, string $name = 'Organizer'): PayoutAccount
    {
        $organization = Organization::factory()->create(['name' => $name]);

        return PayoutAccount::factory()->for($organization)->create(['type' => $type, 'account_name' => $name, 'details' => $details, 'verified_at' => now()]);
    }

    private function payout(PayoutAccount $account, int $amount, ?SettlementStatus $settlementStatus): Payout
    {
        $settlement = $settlementStatus === null ? null : Settlement::create([
            'organization_id' => $account->organization_id, 'period_start' => now(), 'period_end' => now(), 'status' => $settlementStatus,
            'gross' => $amount, 'platform_fee' => 0, 'gateway_fee' => 0, 'vat' => 0, 'addons' => 0, 'refunds' => 0, 'net' => $amount,
        ]);

        return Payout::create(['organization_id' => $account->organization_id, 'settlement_id' => $settlement?->id, 'payout_account_id' => $account->id, 'amount' => $amount, 'status' => PayoutStatus::Pending]);
    }
}
