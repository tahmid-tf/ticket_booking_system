<?php

namespace App\Models;

use Database\Factories\WaitingRoomEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One browser session's place in an event's virtual waiting room.
 */
#[Fillable(['event_id', 'token', 'session_id', 'user_id', 'ip_address', 'joined_at', 'position', 'admitted_at', 'expires_at'])]
class WaitingRoomEntry extends Model
{
    /** @use HasFactory<WaitingRoomEntryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
            'position' => 'integer',
            'admitted_at' => 'datetime',
            'expires_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
