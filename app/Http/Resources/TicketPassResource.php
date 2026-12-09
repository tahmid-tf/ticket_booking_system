<?php

namespace App\Http\Resources;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Support\Tickets\TicketLinks;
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
        $isLive = in_array($this->status, [TicketStatus::Valid, TicketStatus::Used], true);

        return [
            'ulid' => $this->ulid,
            'code' => $isLive ? $this->qrPayload() : null,
            'short_code' => $isLive ? $this->short_code : null,
            'status' => $this->status->value,
            'event_slug' => $event->slug,
            'event_title' => $event->title,
            'starts_at' => $event->starts_at->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'is_past' => ($event->ends_at ?? $event->starts_at)->isPast(),
            'venue' => $event->is_online ? null : collect([$event->venue?->name, $event->city?->localizedName(app()->getLocale())])->filter()->implode(', '),
            'ticket_type' => $this->ticketType->name,
            'holder' => $this->holder_name,
            'seat' => $this->seat?->label,
            'gates' => $this->gateNames(),
            'order_reference' => $this->order->reference,
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'can_transfer' => $this->status === TicketStatus::Valid && $this->checked_in_at === null && $event->starts_at->isFuture(),
            'links' => [
                'view' => route('tickets.show', [$this->ulid, $token]),
                'pdf' => route('tickets.pdf', [$this->ulid, $token]),
                'apple' => $isLive && app(AppleWalletPass::class)->enabled() ? route('tickets.wallet.apple', [$this->ulid, $token]) : null,
                'google' => $isLive && app(GoogleWalletPass::class)->enabled() ? route('tickets.wallet.google', [$this->ulid, $token]) : null,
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
