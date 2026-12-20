<?php

namespace App\Support\Events;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reads the place behind a link shared from Google Maps. No API key is needed:
 * short links redirect to a full address that holds the name and coordinates.
 */
class GoogleMapsLink
{
    private const COORDINATES = '(-?\d{1,2}(?:\.\d+)?),\s*(-?\d{1,3}(?:\.\d+)?)';

    /**
     * The link inside shared text, which may also hold the name of the place.
     */
    public static function extract(string $text): ?string
    {
        if (! preg_match('#(?:https?://)?(?:[a-z0-9-]+\.)+[a-z]{2,}/\S+#i', $text, $matches)) {
            return null;
        }

        $url = 'https://'.preg_replace('#^https?://#i', '', $matches[0]);

        return self::isGoogleMaps($url) ? $url : null;
    }

    public static function isGoogleMaps(string $url): bool
    {
        return self::isShort($url) || self::isFull($url);
    }

    /** The same area UpdateScheduleRequest accepts. */
    public static function isInBangladesh(float $latitude, float $longitude): bool
    {
        return $latitude >= 20 && $latitude <= 27 && $longitude >= 88 && $longitude <= 93;
    }

    /**
     * Follow up to three short links, then read the coordinates from the full Maps URL.
     * Fall back to the place ID when the URL has no coordinates.
     *
     * @return array{latitude: float, longitude: float, map_place: ?string}|null null when the link has no location
     */
    public function locate(string $url): ?array
    {
        // Only Google's own short links are followed, one redirect at a time, so a
        // pasted link can never make the server call another address.
        for ($redirects = 0; self::isShort($url) && $redirects < 3; $redirects++) {
            $url = (string) $this->get($url)?->header('Location');
        }

        if (! self::isFull($url)) {
            return null;
        }

        $coordinates = $this->coordinatesIn($url) ?? $this->coordinatesOfPlaceId($url);

        return $coordinates === null ? null : [
            'latitude' => round($coordinates[0], 6),
            'longitude' => round($coordinates[1], 6),
            'map_place' => $this->placeName($url),
        ];
    }

    private static function isShort(string $url): bool
    {
        return preg_match('#^https://(maps\.app\.goo\.gl/|goo\.gl/maps/)[\w-]#', $url) === 1;
    }

    private static function isFull(string $url): bool
    {
        return preg_match('#^https://((www\.)?google\.(com|[a-z]{2}|com?\.[a-z]{2})/maps|maps\.google\.(com|[a-z]{2}|com?\.[a-z]{2}))([/?]|$)#', $url) === 1;
    }

    /**
     * @return array{float, float}|null
     */
    private function coordinatesIn(string $url): ?array
    {
        $decoded = urldecode($url);

        // The place itself, then a dropped pin, and last the middle of the visible map.
        $patterns = [
            '/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/',
            '/[?&](?:q|query|ll|destination)=(?:loc:)?'.self::COORDINATES.'/',
            '#/maps/(?:place|search)/'.self::COORDINATES.'#',
            '/@'.self::COORDINATES.'/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $decoded, $matches)) {
                return [(float) $matches[1], (float) $matches[2]];
            }
        }

        return null;
    }

    /**
     * Links shared from phones may name the place only by its ID. Google's embedded
     * map of that ID opens centred on the place.
     *
     * @return array{float, float}|null
     */
    private function coordinatesOfPlaceId(string $url): ?array
    {
        if (! preg_match('/0x[0-9a-f]+:0x([0-9a-f]{1,16})\b/i', urldecode($url), $matches)) {
            return null;
        }

        // The ID is an unsigned 64-bit number, larger than PHP's signed integers.
        $id = sprintf('%u', unpack('J', hex2bin(str_pad($matches[1], 16, '0', STR_PAD_LEFT)))[1]);
        $html = $this->get('https://www.google.com/maps/embed?origin=mfe&pb=!1m3!3m2!1m1!4s'.$id)?->body() ?? '';

        return preg_match('/\[\[\[\d+(?:\.\d+)?,(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)\]/', $html, $center)
            ? [(float) $center[2], (float) $center[1]]
            : null;
    }

    private function placeName(string $url): ?string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $name = preg_match('#/maps/place/([^/@?]+)#', $url, $matches) ? urldecode($matches[1]) : ($query['q'] ?? null);

        // Dropped pins are named after their coordinates, e.g. 23°47'17.4"N.
        if (! is_string($name) || blank($name) || preg_match('/^(loc:)?-?\d+[.°]\d+/u', $name)) {
            return null;
        }

        return Str::limit(trim(mb_scrub($name)), 255, '');
    }

    private function get(string $url): ?Response
    {
        try {
            return Http::withoutRedirecting()->timeout(5)->get($url);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
