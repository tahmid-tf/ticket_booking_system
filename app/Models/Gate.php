<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['event_id', 'name', 'ticket_type_ids'])]
class Gate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ticket_type_ids' => 'array'];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return HasMany<ScanLog, $this>
     */
    public function scanLogs(): HasMany
    {
        return $this->hasMany(ScanLog::class);
    }

    public function admits(TicketType|int $ticketType): bool
    {
        $id = $ticketType instanceof TicketType ? $ticketType->id : $ticketType;

        return $this->ticket_type_ids === null || in_array($id, $this->ticket_type_ids, true);
    }
}
