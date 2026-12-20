<?php

namespace App\Models;

use App\Enums\DeletionRequestStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Enums\RefundStatus;
use App\Models\Concerns\HasPublicUlid;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Keep the buyer's selection, totals and checkout details together from reservation
 * through payment. One order can have several payment attempts.
 */
#[Fillable([
    'reference', 'event_id', 'organization_id', 'user_id', 'entered_by_id', 'remarks', 'entered_at', 'buyer_name', 'buyer_email', 'buyer_phone', 'status',
    'subtotal', 'discount', 'platform_fee', 'gateway_fee', 'vat', 'total', 'organizer_net', 'fee_snapshot', 'checkout_data', 'failure_reason',
    'promo_code_id', 'gateway', 'idempotency_key', 'locale', 'ip_address', 'paid_at', 'expires_at',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, HasPublicUlid, SoftDeletes;

    /** Unambiguous characters for buyer-facing order references (no 0/O, 1/I). */
    private const REFERENCE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Give each order a reference for buyers and a separate key for identifying repeated
     * requests.
     */
    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->reference ??= self::generateReference();
            $order->idempotency_key ??= (string) Str::uuid();
        });
    }

    /**
     * Check deleted orders too so a reference printed on an old receipt never points to a
     * different order.
     */
    public static function generateReference(): string
    {
        do {
            $reference = '';

            for ($i = 0; $i < 8; $i++) {
                $reference .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
            }
        } while (self::withTrashed()->where('reference', $reference)->exists());

        return $reference;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'gateway' => PaymentGateway::class,
            'subtotal' => 'integer',
            'discount' => 'integer',
            'platform_fee' => 'integer',
            'gateway_fee' => 'integer',
            'vat' => 'integer',
            'total' => 'integer',
            'organizer_net' => 'integer',
            'fee_snapshot' => 'array',
            'checkout_data' => 'array',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'entered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The organizer team member who added this order as a custom entry.
     *
     * @return BelongsTo<User, $this>
     */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by_id');
    }

    public function isCustomEntry(): bool
    {
        return $this->entered_at !== null;
    }

    /**
     * How the order was paid, as organizers see it: "Custom entry" for orders
     * added by hand, otherwise the payment gateway.
     */
    public function paymentLabel(): ?string
    {
        return $this->isCustomEntry() ? __('Custom entry') : $this->gateway?->getLabel();
    }

    /**
     * @return BelongsTo<PromoCode, $this>
     */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * Deletion requests from managers that no owner has answered yet.
     *
     * @return HasMany<TicketDeletionRequest, $this>
     */
    public function pendingDeletionRequests(): HasMany
    {
        return $this->hasMany(TicketDeletionRequest::class)->where('status', DeletionRequestStatus::Pending);
    }

    /**
     * @return HasMany<TicketDeletion, $this>
     */
    public function ticketDeletions(): HasMany
    {
        return $this->hasMany(TicketDeletion::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * @return HasMany<InventoryHold, $this>
     */
    public function holds(): HasMany
    {
        return $this->hasMany(InventoryHold::class);
    }

    public function isPending(): bool
    {
        return $this->status === OrderStatus::Pending;
    }

    /**
     * A pending order whose holds have run out.
     */
    public function isExpired(): bool
    {
        return $this->isPending() && $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * What the organizer gives back when the event is cancelled: the ticket
     * price without the fees, less anything already refunded.
     */
    public function ticketPriceToRefund(): int
    {
        $refunded = (int) $this->refunds->whereIn('status', [RefundStatus::Succeeded, RefundStatus::Pending, RefundStatus::Processing])->sum('amount');

        return max(0, $this->subtotal - $this->discount - $refunded);
    }

    /**
     * Partially refunded orders still count as paid. Keep this check aligned with the paid
     * query scope.
     */
    public function isPaid(): bool
    {
        return in_array($this->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function paid(Builder $query): void
    {
        $query->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded]);
    }
}
