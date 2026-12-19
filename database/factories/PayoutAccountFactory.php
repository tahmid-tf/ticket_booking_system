<?php

namespace Database\Factories;

use App\Enums\PayoutAccountType;
use App\Models\Organization;
use App\Models\PayoutAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayoutAccount>
 */
class PayoutAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $wallet = '+88'.fake()->numerify('017########');

        return [
            'organization_id' => Organization::factory(),
            'type' => PayoutAccountType::Bkash,
            'account_name' => fake()->name(),
            'details' => ['wallet_number' => $wallet],
            'display_hint' => 'bKash ••'.substr($wallet, -3),
            'is_default' => true,
        ];
    }
}
