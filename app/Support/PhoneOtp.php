<?php

namespace App\Support;

use App\Support\Sms\SmsManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * One-time SMS codes for phone verification and passwordless login.
 * Codes are stored hashed in the cache, expire after 5 minutes and are
 * burned after 5 wrong attempts. Sending is limited per phone number.
 */
class PhoneOtp
{
    public const PURPOSE_VERIFY = 'verify';

    public const PURPOSE_LOGIN = 'login';

    private const TTL_SECONDS = 300;

    private const MAX_ATTEMPTS = 5;

    public function __construct(private SmsManager $sms) {}

    /**
     * Share sending limits across all codes for a phone number. Store the code by purpose
     * so a login code cannot also confirm a ticket lookup.
     *
     * @throws ValidationException when the phone is sending too often
     */
    public function send(string $phone, string $purpose, string $field = 'phone'): void
    {
        foreach ([["otp-send:{$phone}", 1, 60], ["otp-send-hourly:{$phone}", 5, 3600]] as [$key, $max, $decay]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    $field => __('Please wait :seconds seconds before requesting another code.', ['seconds' => RateLimiter::availableIn($key)]),
                ]);
            }
        }

        RateLimiter::hit("otp-send:{$phone}", 60);
        RateLimiter::hit("otp-send-hourly:{$phone}", 3600);

        $code = $this->testCode() ?? str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $expiresAt = now()->addSeconds(self::TTL_SECONDS);

        Cache::put($this->key($phone, $purpose), ['hash' => $this->hash($code), 'attempts' => 0, 'expires_at' => $expiresAt->getTimestamp()], $expiresAt);

        $this->sms->sendMessage($phone, __(':code is your :brand verification code. It expires in 5 minutes. Never share it.', [
            'code' => $code,
            'brand' => config('brand.name'),
        ]));
    }

    /**
     * Check a code; a correct code is consumed so it cannot be reused.
     */
    public function verify(string $phone, string $purpose, string $code): bool
    {
        $key = $this->key($phone, $purpose);
        $entry = Cache::get($key);

        if ($entry === null) {
            return false;
        }

        if (hash_equals($entry['hash'], $this->hash($code))) {
            Cache::forget($key);

            return true;
        }

        $entry['attempts']++;

        // Keep the original expiry: wrong guesses must not extend a code's life.
        $entry['attempts'] >= self::MAX_ATTEMPTS
            ? Cache::forget($key)
            : Cache::put($key, $entry, now()->setTimestamp($entry['expires_at']));

        return false;
    }

    /**
     * The fixed code from SMS_TEST_CODE, used only while no SMS gateway is
     * configured and never in production, so local and staging sign-ins work
     * without a provider.
     */
    private function testCode(): ?string
    {
        $code = (string) config('services.sms.test_code');

        if ($code === '' || app()->isProduction() || $this->sms->hasCredentials()) {
            return null;
        }

        return $code;
    }

    private function key(string $phone, string $purpose): string
    {
        return "otp:{$purpose}:{$phone}";
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
