<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\City;
use App\Support\Discovery\EventCatalog;
use App\Support\Seo\PageMeta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Build the home feed for the visitor's preferred city and include the current
 * announcement and search filters.
 */
class HomeController extends Controller
{
    public const CITY_COOKIE = 'city';

    public function __invoke(Request $request, EventCatalog $catalog): Response
    {
        $city = $this->preferredCity($request);

        return Inertia::render('home', [
            'feed' => $catalog->homeFeed($city),
            'city' => $city ? ['slug' => $city->slug, 'name' => $city->localizedName(app()->getLocale())] : null,
            'banner' => $this->banner(),
        ] + $catalog->filterOptions())->withViewData('meta', PageMeta::make(
            __('Event tickets in Bangladesh').' · '.config('brand.name'),
            __('Concerts, comedy, festivals and more. Pay with bKash or card, get your ticket in seconds.'),
            jsonLd: [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => config('brand.name'),
                'url' => route('home'),
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => route('events.index').'?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ));
    }

    /**
     * @return array{id: int, title: string, url: string|null}|null
     */
    private function banner(): ?array
    {
        $banner = Banner::showing()->orderBy('sort_order')->orderByDesc('id')->first();

        return $banner ? ['id' => $banner->id, 'title' => $banner->localizedTitle(), 'url' => $banner->link_url] : null;
    }

    /**
     * Remember the city selected through ?city= for a year and reuse it on later visits.
     */
    private function preferredCity(Request $request): ?City
    {
        $slug = $request->query('city', $request->cookie(self::CITY_COOKIE));
        $city = is_string($slug) ? City::active()->where('slug', $slug)->first() : null;

        if ($request->has('city')) {
            Cookie::queue(self::CITY_COOKIE, $city?->slug ?? '', $city ? 60 * 24 * 365 : -1);
        }

        return $city;
    }
}
