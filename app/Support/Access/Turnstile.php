<?php

namespace App\Support\Access;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Cloudflare Turnstile bot check, verified server-side over HTTP.
 * Turned off when no secret is configured.
 */
class Turnstile
{
    public const FIELD = 'cf-turnstile-response';

    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function enabled(): bool
    {
        return filled(config('services.turnstile.secret')) && filled(config('services.turnstile.site_key'));
    }

    public static function siteKey(): ?string
    {
        return self::enabled() ? config('services.turnstile.site_key') : null;
    }

    public function verify(?string $token, ?string $ip): bool
    {
        if (! self::enabled()) {
            return true;
        }

        if (blank($token) || strlen($token) > 2048) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, array_filter([
                'secret' => config('services.turnstile.secret'),
                'response' => $token,
                'remoteip' => $ip,
            ]));
        } catch (\Throwable $exception) {
            report($exception);

            return false;
        }

        return $response->successful() && $response->json('success') === true;
    }

    /**
     * @throws ValidationException
     */
    public function ensure(?string $token, ?string $ip): void
    {
        if (! $this->verify($token, $ip)) {
            throw ValidationException::withMessages([self::FIELD => __('Please confirm you are not a robot and try again.')]);
        }
    }
}
