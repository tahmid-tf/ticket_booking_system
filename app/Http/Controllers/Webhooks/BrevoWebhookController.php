<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\MessageStatus;
use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Support\Tickets\TicketDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Brevo transactional email events (delivered, bounces, blocks). Configure the
 * webhook URL in Brevo with ?token=BREVO_WEBHOOK_SECRET.
 */
class BrevoWebhookController extends Controller
{
    private const STATUSES = [
        'delivered' => MessageStatus::Delivered,
        'hard_bounce' => MessageStatus::Bounced,
        'invalid_email' => MessageStatus::Bounced,
        'blocked' => MessageStatus::Bounced,
        'spam' => MessageStatus::Bounced,
        'error' => MessageStatus::Failed,
    ];

    /**
     * Handle a single delivery notice or a batch. Preserve a recorded bounce even if a
     * later notification reports delivery.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('services.brevo.webhook_secret');

        if ($secret === '' || ! hash_equals($secret, (string) $request->query('token'))) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $events = array_is_list($request->all()) ? $request->all() : [$request->all()];

        foreach ($events as $event) {
            $status = self::STATUSES[$event['event'] ?? ''] ?? null;
            $messageId = TicketDelivery::messageId($event['message-id'] ?? null);

            if ($status === null || $messageId === null) {
                continue;
            }

            EmailLog::where('provider_message_id', $messageId)
                ->where('status', '!=', MessageStatus::Bounced)
                ->update(['status' => $status, 'error' => $status === MessageStatus::Delivered ? null : ($event['reason'] ?? $event['event'])]);
        }

        return response()->json(['status' => 'ok']);
    }
}
