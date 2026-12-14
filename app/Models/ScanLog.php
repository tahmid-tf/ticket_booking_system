<?php

namespace App\Models;

use App\Enums\ScanResult;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ulid', 'event_id', 'ticket_id', 'scanner_device_id', 'gate_id', 'user_id', 'scanned_code', 'result', 'was_offline', 'scanned_at', 'synced_at'])]
class ScanLog extends Model
{
    use HasPublicUlid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'result' => ScanResult::class,
            'was_offline' => 'boolean',
            'scanned_at' => 'datetime',
            'synced_at' => 'datetime',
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
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return BelongsTo<ScannerDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(ScannerDevice::class, 'scanner_device_id');
    }

    /**
     * The team member who scanned the ticket.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Gate, $this>
     */
    public function gate(): BelongsTo
    {
        return $this->belongsTo(Gate::class);
    }
}
