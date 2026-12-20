<?php

namespace App\Support\Monitoring;

use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;

/**
 * Removes buyers' personal data and ticket codes from error reports before
 * they leave the server. Registered as Sentry's before_send callback.
 */
class SentryScrubber
{
    public const REDACTED = '[redacted]';

    /** Request and context keys whose values are always dropped. */
    private const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'current_password', 'code', 'otp', 'token', 'secret', 'ticket_secret',
        'phone', 'buyer_phone', 'holder_phone', 'recipient_phone', 'email', 'buyer_email', 'holder_email', 'recipient_email',
        'tin', 'bin', 'trade_licence', 'account_number', 'details', 'payload', 'authorization', 'cookie', 'x-xsrf-token', 'x-csrf-token',
    ];

    /** Patterns removed from free text: emails, Bangladeshi mobile numbers, signed ticket codes, 12-digit barcodes. */
    private const PATTERNS = [
        '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i',
        '/(?:\+?88)?01[3-9]\d{8}\b/',
        '/\bT[12]\.[0-9A-Z]{26}(?:\.\d+)?\.[0-9a-f]{8,}\b/i',
        '/\b\d{12}\b/',
    ];

    /**
     * Remove the user identity and scrub exception messages, request data and breadcrumbs
     * before sending the error report.
     */
    public static function beforeSend(Event $event, ?EventHint $hint = null): ?Event
    {
        if ($event->getMessage() !== null) {
            $event->setMessage(self::scrubText($event->getMessage()));
        }

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::scrubText($exception->getValue()));
        }

        $event->setRequest(self::scrubArray($event->getRequest()));
        $event->setExtra(self::scrubArray($event->getExtra()));
        $event->setUser(null);

        $event->setBreadcrumb(array_map(function (Breadcrumb $breadcrumb) {
            return $breadcrumb->getMessage() === null ? $breadcrumb : $breadcrumb->withMessage(self::scrubText($breadcrumb->getMessage()));
        }, $event->getBreadcrumbs()));

        return $event;
    }

    public static function scrubText(string $text): string
    {
        return preg_replace(self::PATTERNS, self::REDACTED, $text) ?? self::REDACTED;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function scrubArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                $data[$key] = self::REDACTED;
            } elseif (is_array($value)) {
                $data[$key] = self::scrubArray($value);
            } elseif (is_string($value)) {
                $data[$key] = self::scrubText($value);
            }
        }

        return $data;
    }
}
