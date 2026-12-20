<?php

namespace App\Support\Sms;

use App\Enums\MessageStatus;
use App\Models\Organization;
use App\Models\SmsLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Manager;

/**
 * Sends SMS through the configured driver (services.sms.driver) and records
 * every attempt in sms_logs: "http" for a real gateway, "log" for local work.
 */
class SmsManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return $this->config->get('services.sms.driver', 'log');
    }

    public function createLogDriver(): SmsDriver
    {
        return new LogSmsDriver;
    }

    public function createHttpDriver(): SmsDriver
    {
        return new HttpSmsDriver($this->config->get('services.sms'));
    }

    /**
     * Whether a real gateway is set up: the http driver with a URL and an API key.
     */
    public function hasCredentials(): bool
    {
        return $this->getDefaultDriver() === 'http'
            && filled($this->config->get('services.sms.url'))
            && filled($this->config->get('services.sms.key'));
    }

    /**
     * Create the log before contacting the provider. A provider failure returns a failed
     * log entry so callers can decide whether to retry.
     */
    public function sendMessage(string $to, string $message, ?Model $related = null, ?Organization $billedTo = null): SmsLog
    {
        $log = SmsLog::create([
            'organization_id' => $billedTo?->id,
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
            'to' => $to,
            'message' => $message,
            'segments' => self::segments($message),
            'driver' => $this->getDefaultDriver(),
            'status' => MessageStatus::Queued,
        ]);

        try {
            $providerId = $this->driver()->send($to, $message);
            $log->update(['status' => MessageStatus::Sent, 'provider_message_id' => $providerId]);
        } catch (SmsException $exception) {
            $log->update(['status' => MessageStatus::Failed, 'error' => $exception->getMessage()]);
        }

        return $log;
    }

    /**
     * SMS parts: 160/153 chars for GSM text, 70/67 for Unicode (e.g. Bangla).
     */
    public static function segments(string $message): int
    {
        $isGsm = preg_match('/^[\x20-\x7E\r\n]*$/', $message) === 1;
        $length = mb_strlen($message);
        [$single, $multi] = $isGsm ? [160, 153] : [70, 67];

        return $length <= $single ? 1 : (int) ceil($length / $multi);
    }
}
