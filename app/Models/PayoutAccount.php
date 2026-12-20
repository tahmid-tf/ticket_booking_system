<?php

namespace App\Models;

use App\Enums\PayoutAccountType;
use App\Support\PhoneNumber;
use Database\Factories\PayoutAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Store the bank or wallet details used to pay an organizer. Use display_hint wherever
 * the full account number should stay private.
 */
#[Fillable(['organization_id', 'type', 'account_name', 'details', 'display_hint', 'is_default', 'verified_at'])]
#[Hidden(['details'])]
class PayoutAccount extends Model
{
    /** @use HasFactory<PayoutAccountFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PayoutAccountType::class,
            'details' => 'encrypted:array',
            'is_default' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * The account in one line with its full number, e.g. "bKash 01712345678".
     * Only for people allowed to see it; use display_hint everywhere else.
     */
    public function fullLabel(): string
    {
        $number = $this->details['account_number'] ?? $this->walletNumber();

        return $number === null ? $this->display_hint : "{$this->provider()} {$number}";
    }

    /**
     * Every detail with its name, in full.
     *
     * @return list<array{label: string, value: string}>
     */
    public function describe(): array
    {
        $rows = [
            __('Account type') => $this->type === PayoutAccountType::Bank ? __('Bank account') : $this->provider(),
            __('Account holder name') => $this->account_name,
            __('Bank name') => $this->details['bank_name'] ?? null,
            __('Branch') => $this->details['branch'] ?? null,
            __('Account number') => $this->details['account_number'] ?? null,
            __('Routing number') => $this->details['routing_number'] ?? null,
            __('Wallet number') => $this->walletNumber(),
        ];

        return collect($rows)->filter()->map(fn (string $value, string $label) => ['label' => $label, 'value' => $value])->values()->all();
    }

    /**
     * For the organizer's own pages, in full.
     *
     * @return array{type: string, account_name: string, label: string, details: list<array{label: string, value: string}>}
     */
    public function present(): array
    {
        return ['type' => $this->type->value, 'account_name' => $this->account_name, 'label' => $this->fullLabel(), 'details' => $this->describe()];
    }

    private function provider(): string
    {
        return match ($this->type) {
            PayoutAccountType::Bkash => 'bKash',
            PayoutAccountType::Nagad => 'Nagad',
            PayoutAccountType::Bank => $this->details['bank_name'] ?? __('Bank account'),
        };
    }

    private function walletNumber(): ?string
    {
        $wallet = $this->details['wallet_number'] ?? null;

        return $wallet === null ? null : PhoneNumber::local($wallet);
    }
}
