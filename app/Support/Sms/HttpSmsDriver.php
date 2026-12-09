<?php

namespace App\Support\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

/**
 * One configurable driver for the many Bangladeshi bulk-SMS gateways that take
 * an API key, sender ID, number and message as form fields or query params.
 */
class HttpSmsDriver implements SmsDriver
{
    /**
     * @param  array{url: string|null, key: string|null, sender_id: string|null, method: string, params: array{key: string, sender: string, to: string, message: string}, number_format: string, success_field: string|null, success_value: string|null, message_id_field: string|null}  $config
     */
    public function __construct(private array $config) {}

    public function send(string $to, string $message): ?string
    {
        if (blank($this->config['url'])) {
            throw new SmsException('SMS_API_URL is not set.');
        }

        $params = $this->config['params'];
        $payload = array_filter([
            $params['key'] => $this->config['key'],
            $params['sender'] => $this->config['sender_id'],
            $params['to'] => $this->formatNumber($to),
            $params['message'] => $message,
        ], fn ($value) => $value !== null && $value !== '');

        try {
            $request = Http::timeout(15)->acceptJson();
            $response = strtolower($this->config['method']) === 'get'
                ? $request->get($this->config['url'], $payload)
                : $request->asForm()->post($this->config['url'], $payload);
        } catch (ConnectionException $exception) {
            throw new SmsException('SMS provider unreachable: '.$exception->getMessage());
        }

        if ($response->failed()) {
            throw new SmsException("SMS provider returned HTTP {$response->status()}: ".mb_substr($response->body(), 0, 300));
        }

        $json = $response->json();

        if (filled($this->config['success_field']) && (string) Arr::get((array) $json, $this->config['success_field']) !== (string) $this->config['success_value']) {
            throw new SmsException('SMS provider rejected the message: '.mb_substr($response->body(), 0, 300));
        }

        $messageId = filled($this->config['message_id_field']) ? Arr::get((array) $json, $this->config['message_id_field']) : null;

        return $messageId === null ? null : (string) $messageId;
    }

    /**
     * Stored numbers are E.164 (+8801XXXXXXXXX).
     */
    private function formatNumber(string $e164): string
    {
        return match ($this->config['number_format']) {
            'e164' => $e164,
            'local' => '0'.substr($e164, 4),
            default => ltrim($e164, '+'),
        };
    }
}
