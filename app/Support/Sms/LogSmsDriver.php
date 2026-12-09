<?php

namespace App\Support\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Development driver: writes messages to the application log instead of sending.
 */
class LogSmsDriver implements SmsDriver
{
    public function send(string $to, string $message): ?string
    {
        Log::info("SMS to {$to}: {$message}");

        return null;
    }
}
