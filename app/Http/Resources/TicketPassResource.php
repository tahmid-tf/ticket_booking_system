<?php

namespace App\Http\Resources;

use App\Enums\EventStatus;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Support\Tickets\RotatingCode;
use App\Support\Tickets\TicketLinks;
use App\Support\Tickets\TicketTransferrer;
use App\Support\Tickets\Wallet\AppleWalletPass;
use App\Support\Tickets\Wallet\GoogleWalletPass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Everything the mobile ticket needs to render, including offline.
 *
 * @mixin Ticket
 */
class TicketPassResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $event = $this->event;
        $token = TicketLinks::token($this->ulid);
        $isCancelled = $event->status === EventStatus::Cancelled;
        $isLive = ! $isCancelled && in_array($this->status, [TicketStatus::Valid, TicketStatus::Used], true);
        $rotating = $event->rotating_qr;

        return [
            'ulid' => $this->ulid,
            'number' => $this->number,
            'code' => $isLive && ! $rotating ? $this->qrPayload() : null,
            'short_code' => $isLive && ! $rotating ? $this->short_code : null,
            // Only this ticket's key, never the event secret: enough to draw the live code.
            'rotation_key' => $isLive && $rotating ? RotatingCode::key($this->ulid, $event->ticket_secret) : null,
            'requires_id_check' => $event->requires_id_check,
            'status' => $this->status->value,
            'event_cancelled' => $isCancelled,
            'event_slug' => $event->slug,
            'event_title' => $event->title,
            'starts_at' => $event->starts_at->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'is_past' => ($event->ends_at ?? $event->starts_at)->isPast(),
            'venue' => $event->is_online ? null : collect([$event->venue?->name, $event->city?->localizedName(app()->getLocale())])->filter()->implode(', '),
            'ticket_type' => $this->ticketType->name,
            'holder' => $this->holder_name,
            'seat' => $this->seat?->label,
            'gates' => config('features.gates') ? $this->gateNames() : null,
            'order_reference' => $this->order->reference,
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'can_transfer' => config('features.ticket_transfers') && $this->status === TicketStatus::Valid && $this->checked_in_at === null && $event->starts_at->isFuture() && TicketTransferrer::blockedReason($this->resource) === null,
            'transfer_blocked' => config('features.ticket_transfers') && $this->status === TicketStatus::Valid ? TicketTransferrer::blockedReason($this->resource) : null,
            'links' => [
                'view' => route('tickets.show', [$this->ulid, $token]),
                'pdf' => route('tickets.pdf', [$this->ulid, $token]),
                'apple' => $isLive && ! $rotating && app(AppleWalletPass::class)->enabled() ? route('tickets.wallet.apple', [$this->ulid, $token]) : null,
                'google' => $isLive && ! $rotating && app(GoogleWalletPass::class)->enabled() ? route('tickets.wallet.google', [$this->ulid, $token]) : null,
            ],
        ];
    }

    /**
     * Eager loads the resource needs.
     *
     * @return list<string>
     */
    public static function relations(): array
    {
        return ['event.venue', 'event.city', 'event.gates', 'ticketType', 'seat', 'order'];
    }
}
