<?php

namespace App\Models;

use App\Enums\MessageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Track an outgoing email and its delivery status. The related record identifies what
 * prompted the message.
 */
#[Fillable(['related_type', 'related_id', 'to', 'subject', 'mailable', 'provider_message_id', 'status', 'error'])]
class EmailLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => MessageStatus::class];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function related(): MorphTo
    {
        return $this->morphTo();
    }
}
