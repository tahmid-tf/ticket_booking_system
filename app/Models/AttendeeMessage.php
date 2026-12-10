<?php

namespace App\Models;

use App\Enums\MessageStatus;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An email or SMS an organizer sent to an event's ticket holders.
 */
#[Fillable(['organization_id', 'event_id', 'user_id', 'channel', 'audience', 'subject', 'body', 'recipients', 'segments', 'free_messages', 'cost', 'vat', 'sent', 'failed', 'status'])]
class AttendeeMessage extends Model
{
    use HasPublicUlid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MessageStatus::class,
            'recipients' => 'integer',
            'segments' => 'integer',
            'free_messages' => 'integer',
            'cost' => 'integer',
            'vat' => 'integer',
            'sent' => 'integer',
            'failed' => 'integer',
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
