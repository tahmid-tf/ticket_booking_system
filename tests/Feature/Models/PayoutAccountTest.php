<?php

namespace Tests\Feature\Models;

use App\Models\PayoutAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayoutAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_details_are_encrypted_at_rest_and_hidden_from_serialization(): void
    {
        $account = PayoutAccount::factory()->create(['details' => ['wallet' => '01712345678']]);

        $stored = DB::table('payout_accounts')->where('id', $account->id)->value('details');

        $this->assertStringNotContainsString('01712345678', $stored);
        $this->assertSame(['wallet' => '01712345678'], $account->fresh()->details);
        $this->assertArrayNotHasKey('details', $account->toArray());
    }
}
