<?php

namespace App\Support\Seo;

/**
 * Meta tags rendered into the server HTML (app.blade.php), so link previews and
 * crawlers see them without running JavaScript.
 */
final class PageMeta
{
    /**
     * @param  array<string, mixed>|null  $jsonLd
     * @return array{title: string, description: string, url: string, image: string|null, type: string, robots: string, json_ld: array<string, mixed>|null}
     */
    public static function make(string $title, string $description, ?string $image = null, string $type = 'website', bool $index = true, ?array $jsonLd = null, ?string $url = null): array
    {
        return [
            'title' => $title,
            'description' => $description,
            'url' => $url ?? url()->current(),
            'image' => $image,
            'type' => $type,
            'robots' => $index ? 'index,follow' : 'noindex,nofollow',
            'json_ld' => $jsonLd,
        ];
    }
}
