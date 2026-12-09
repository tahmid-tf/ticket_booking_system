<?php

namespace App\Support\Sms;

interface SmsDriver
{
    /**
     * Send a message and return the provider's message id, if it gives one.
     *
     * @throws SmsException when the provider rejects the message
     */
    public function send(string $to, string $message): ?string;
}
