<?php

namespace App\Models;

use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Models\Concerns\HasPublicUlid;
use App\Support\Tickets\TicketNumbers;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * QR payload: "T1.{ulid}.{signature}"; barcode: 12-digit short_code (Code128).
 * The signature is an HMAC of the ULID keyed by the event's ticket_secret, so
 * offline scanners holding that secret can verify tickets without the server.
 */
#[Fillable(['ulid', 'short_code', 'number', 'order_id', 'order_item_id', 'event_id', 'ticket_type_id', 'seat_id', 'holder_name', 'holder_phone', 'holder_email', 'status', 'signature', 'checked_in_at', 'transfer_count'])]
#[Hidden(['signature', 'active_seat_id'])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory, HasPublicUlid, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'transfer_count' => 0,
    ];

    public const QR_PREFIX = 'T1';

    /**
     * Assign both the numeric barcode used by scanners and the event ticket number a holder
     * can read to gate staff.
     */
    protected static function booted(): void
    {
        static::creating(function (Ticket $ticket) {
            $ticket->short_code ??= self::generateShortCode();
            $ticket->number ??= TicketNumbers::next($ticket->event_id);
        });
    }

    /**
     * Reserve barcodes of deleted tickets too. A restored ticket needs its original code to
     * identify it uniquely.
     */
    public static function generateShortCode(): string
    {
        do {
            $code = (string) random_int(100_000_000_000, 999_999_999_999);
        } while (self::withTrashed()->where('short_code', $code)->exists());

        return $code;
    }

    public static function sign(string $ulid, string $secret): string
    {
        return substr(hash_hmac('sha256', $ulid, $secret), 0, 16);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'checked_in_at' => 'datetime',
            'transfer_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<TicketType, $this>
     */
    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class);
    }

    /**
     * @return BelongsTo<Seat, $this>
     */
    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class);
    }

    /**
     * @return HasMany<ScanLog, $this>
     */
    public function scanLogs(): HasMany
    {
        return $this->hasMany(ScanLog::class);
    }

    public function qrPayload(): string
    {
        return implode('.', [self::QR_PREFIX, $this->ulid, $this->signature]);
    }

    /**
     * Gates this ticket may enter by (empty when the event has no gates set up).
     *
     * @return list<string>
     */
    public function gateNames(): array
    {
        return $this->event->gates
            ->filter(fn (Gate $gate) => $gate->admits($this->ticket_type_id))
            ->pluck('name')
            ->values()
            ->all();
    }

    /**
     * The scan that let this ticket in.
     * Use the earliest valid scan time because an offline gate can report an
     * earlier entry after another device has already synced.
     *
     * @return HasOne<ScanLog, $this>
     */
    public function latestValidScan(): HasOne
    {
        return $this->hasOne(ScanLog::class)->ofMany(['scanned_at' => 'min', 'id' => 'min'], fn ($query) => $query->where('result', ScanResult::Valid));
    }

    /**
     * @return HasMany<AttendeeAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(AttendeeAnswer::class);
    }

    /**
     * Check that the signature matches this ticket and event secret. The scanner still
     * checks whether the ticket is eligible for entry.
     */
    public function hasValidSignature(string $secret): bool
    {
        return hash_equals(self::sign($this->ulid, $secret), $this->signature);
    }
}
