<?php

namespace App\Support\Tickets\Wallet;

use App\Models\Ticket;
use RuntimeException;

/**
 * Google Wallet "Save" link: an RS256 JWT, signed with the issuer's service
 * account key, that carries the event ticket class and object inline.
 */
class GoogleWalletPass
{
    /**
     * @param  array{issuer_id: string|null, service_account: string|null}  $config
     */
    public function __construct(private array $config) {}

    public function enabled(): bool
    {
        return filled($this->config['issuer_id']) && is_file((string) $this->config['service_account']);
    }

    public function saveUrl(Ticket $ticket): string
    {
        return 'https://pay.google.com/gp/v/save/'.$this->jwt($ticket);
    }

    public function jwt(Ticket $ticket): string
    {
        $account = json_decode((string) file_get_contents((string) $this->config['service_account']), true);

        if (! isset($account['client_email'], $account['private_key'])) {
            throw new RuntimeException('Google Wallet service account file is incomplete.');
        }

        $claims = [
            'iss' => $account['client_email'],
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => time(),
            'origins' => [config('app.url')],
            'payload' => $this->payload($ticket),
        ];

        $unsigned = self::base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.self::base64Url((string) json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        if (! openssl_sign($unsigned, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signing the Google Wallet pass failed.');
        }

        return $unsigned.'.'.self::base64Url($signature);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Ticket $ticket): array
    {
        $ticket->loadMissing(['event.venue', 'ticketType', 'seat']);
        $event = $ticket->event;
        $issuer = $this->config['issuer_id'];
        $classId = "{$issuer}.event-{$event->id}";
        $text = fn (string $value) => ['defaultValue' => ['language' => app()->getLocale(), 'value' => $value]];

        return [
            'eventTicketClasses' => [array_filter([
                'id' => $classId,
                'issuerName' => config('brand.name'),
                'reviewStatus' => 'UNDER_REVIEW',
                'eventName' => $text($event->title),
                'hexBackgroundColor' => config('brand.colors.primary'),
                'venue' => $event->venue && ! $event->is_online ? ['name' => $text($event->venue->name), 'address' => $text((string) $event->venue->address)] : null,
                'dateTime' => array_filter(['start' => $event->starts_at->toIso8601String(), 'end' => $event->ends_at?->toIso8601String()]),
            ])],
            'eventTicketObjects' => [array_filter([
                'id' => "{$issuer}.{$ticket->ulid}",
                'classId' => $classId,
                'state' => in_array($ticket->status->value, ['valid', 'used'], true) ? 'ACTIVE' : 'INACTIVE',
                'ticketHolderName' => $ticket->holder_name,
                'ticketNumber' => $ticket->short_code,
                'ticketType' => $text($ticket->ticketType->name),
                'seatInfo' => $ticket->seat ? ['seat' => $text($ticket->seat->label)] : null,
                'barcode' => ['type' => 'QR_CODE', 'value' => $ticket->qrPayload(), 'alternateText' => $ticket->short_code],
            ])],
        ];
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
