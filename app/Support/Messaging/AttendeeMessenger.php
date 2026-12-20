<?php

namespace App\Support\Messaging;

use App\Enums\LedgerEntryType;
use App\Enums\MessageStatus;
use App\Enums\TicketStatus;
use App\Jobs\SendAttendeeMessage;
use App\Models\Addon;
use App\Models\AttendeeMessage;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\TaxRule;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Billing\FeeCalculator;
use App\Support\Payouts\PayoutException;
use App\Support\Payouts\PayoutLedger;
use App\Support\Sms\SmsManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Email or SMS to an event's ticket holders. Email is free; SMS uses the
 * plan's monthly allowance first, then the SMS add-on price plus VAT, taken
 * from the organizer's balance.
 */
class AttendeeMessenger
{
    public const AUDIENCES = ['all', 'not_checked_in', 'checked_in'];

    public function __construct(private PayoutLedger $ledger) {}

    /**
     * Unique contacts in the audience: phone numbers for SMS, emails otherwise.
     *
     * @return Collection<int, string>
     */
    public function recipients(Event $event, string $channel, string $audience): Collection
    {
        $column = $channel === 'sms' ? 'holder_phone' : 'holder_email';

        return Ticket::where('event_id', $event->id)
            ->whereIn('status', match ($audience) {
                'not_checked_in' => [TicketStatus::Valid],
                'checked_in' => [TicketStatus::Used],
                default => [TicketStatus::Valid, TicketStatus::Used],
            })
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->pluck($column)
            ->map(fn (string $contact) => $channel === 'email' ? strtolower(trim($contact)) : $contact)
            ->unique()
            ->values();
    }

    /**
     * Count SMS segments across all recipients before applying the monthly allowance. Email
     * has no delivery charge.
     *
     * @return array{recipients: int, segments: int, messages: int, free_messages: int, unit_price: int, cost: int, vat: int, total: int, allowance_left: int}
     */
    public function quote(Organization $organization, Event $event, string $channel, string $audience, string $body): array
    {
        $recipients = $this->recipients($event, $channel, $audience)->count();

        if ($channel !== 'sms') {
            return ['recipients' => $recipients, 'segments' => 0, 'messages' => $recipients, 'free_messages' => 0, 'unit_price' => 0, 'cost' => 0, 'vat' => 0, 'total' => 0, 'allowance_left' => 0];
        }

        $segments = SmsManager::segments($body === '' ? ' ' : $body);
        $messages = $recipients * $segments;
        $allowanceLeft = $this->allowanceLeft($organization);
        $free = min($messages, $allowanceLeft);
        $unitPrice = (int) (Addon::where('slug', 'sms')->value('price') ?? 0);
        $cost = ($messages - $free) * $unitPrice;
        $vat = FeeCalculator::applyBps($cost, TaxRule::vatBps());

        return [
            'recipients' => $recipients,
            'segments' => $segments,
            'messages' => $messages,
            'free_messages' => $free,
            'unit_price' => $unitPrice,
            'cost' => $cost,
            'vat' => $vat,
            'total' => $cost + $vat,
            'allowance_left' => $allowanceLeft,
        ];
    }

    /**
     * SMS parts still free this calendar month under the organizer's plan.
     */
    public function allowanceLeft(Organization $organization): int
    {
        $included = (int) ($organization->currentPlan()?->features['sms_included'] ?? 0);
        $used = (int) AttendeeMessage::where('organization_id', $organization->id)
            ->where('channel', 'sms')
            ->where('created_at', '>=', now(config('brand.display_timezone'))->startOfMonth()->utc())
            ->sum('free_messages');

        return max(0, $included - $used);
    }

    public function send(Organization $organization, Event $event, User $sender, string $channel, string $audience, ?string $subject, string $body): AttendeeMessage
    {
        $message = DB::transaction(function () use ($organization, $event, $sender, $channel, $audience, $subject, $body) {
            // One send at a time per organizer, so allowance and balance checks hold.
            Organization::whereKey($organization->id)->lockForUpdate()->first();

            $quote = $this->quote($organization, $event, $channel, $audience, $body);

            if ($quote['recipients'] === 0) {
                throw new PayoutException(__('Nobody in this audience has a :channel to send to.', ['channel' => $channel === 'sms' ? __('phone number') : __('email address')]));
            }

            if ($quote['total'] > $this->ledger->available($organization)) {
                throw new PayoutException(__('Your available balance does not cover this SMS (:amount). Send it after more sales, or contact us to top up.', ['amount' => number_format($quote['total'] / 100, 2)]));
            }

            $message = AttendeeMessage::create([
                'organization_id' => $organization->id,
                'event_id' => $event->id,
                'user_id' => $sender->id,
                'channel' => $channel,
                'audience' => $audience,
                'subject' => $channel === 'email' ? $subject : null,
                'body' => $body,
                'recipients' => $quote['recipients'],
                'segments' => $quote['segments'],
                'free_messages' => $quote['free_messages'],
                'cost' => $quote['cost'],
                'vat' => $quote['vat'],
                'status' => MessageStatus::Queued,
            ]);

            $attributes = ['event_id' => $event->id, 'description' => __('SMS to :count attendees', ['count' => $quote['recipients']])];

            if ($quote['cost'] > 0) {
                LedgerEntry::record($organization, LedgerEntryType::Addon, -$quote['cost'], $attributes);
            }

            if ($quote['vat'] > 0) {
                LedgerEntry::record($organization, LedgerEntryType::Vat, -$quote['vat'], $attributes);
            }

            return $message;
        });

        SendAttendeeMessage::dispatch($message);

        return $message;
    }
}
