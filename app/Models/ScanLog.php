<?php

namespace App\Models;

use App\Enums\ScanResult;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Record each entry attempt, including refused scans. Keep the scan time separate from
 * the sync time because gate devices can work offline.
 */
#[Fillable(['ulid', 'event_id', 'ticket_id', 'scanner_device_id', 'gate_id', 'user_id', 'scanner_name', 'scanner_phone', 'scanned_code', 'result', 'was_offline', 'scanned_at', 'synced_at'])]
class ScanLog extends Model
{
    use HasPublicUlid;

    /**
     * Keep who held the scanner account at the moment of the scan: its name and
     * phone can change later when other staff take over the same login.
     */
    protected static function booted(): void
    {
        static::creating(function (ScanLog $log): void {
            if ($log->user_id !== null && $log->scanner_name === null) {
                $user = User::withTrashed()->find($log->user_id);
                $log->scanner_name = $user?->name;
                $log->scanner_phone = $user?->phone;
            }
        });
    }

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
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Gate, $this>
     */
    public function gate(): BelongsTo
    {
        return $this->belongsTo(Gate::class);
    }
}
