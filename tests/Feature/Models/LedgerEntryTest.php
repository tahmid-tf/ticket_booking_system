<?php

namespace Tests\Feature\Models;

use App\Enums\LedgerEntryType;
use App\Models\LedgerEntry;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class LedgerEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_record_keeps_a_running_balance_per_organization(): void
    {
        $organization = Organization::factory()->create();
        $other = Organization::factory()->create();

        LedgerEntry::record($organization, LedgerEntryType::Sale, 100_000);
        LedgerEntry::record($other, LedgerEntryType::Sale, 5_000);
        LedgerEntry::record($organization, LedgerEntryType::Refund, -30_000);
        $last = LedgerEntry::record($organization, LedgerEntryType::Payout, -20_000);

        $this->assertSame(50_000, $last->balance_after);
        $this->assertSame(50_000, $organization->balance());
        $this->assertSame(5_000, $other->balance());
    }

    public function test_entries_cannot_be_updated(): void
    {
        $entry = LedgerEntry::record(Organization::factory()->create(), LedgerEntryType::Sale, 100_000);

        $this->expectException(LogicException::class);

        $entry->update(['amount' => 1]);
    }

    public function test_entries_cannot_be_deleted(): void
    {
        $entry = LedgerEntry::record(Organization::factory()->create(), LedgerEntryType::Sale, 100_000);

        $this->expectException(LogicException::class);

        $entry->delete();
    }
}
