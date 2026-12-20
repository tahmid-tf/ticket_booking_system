<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\EventVisibility;
use App\Models\Category;
use App\Models\City;
use App\Models\Event;
use App\Models\Organization;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Cache the public sitemap for an hour. Keep recent ended and cancelled events
 * discoverable alongside upcoming listings.
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $xml = Cache::remember('sitemap.xml', now()->addHour(), function () {
            $urls = [
                ['loc' => route('home'), 'changefreq' => 'hourly', 'priority' => '1.0'],
                ['loc' => route('events.index'), 'changefreq' => 'hourly', 'priority' => '0.9'],
            ];

            if (config('features.public_pricing')) {
                $urls[] = ['loc' => route('pricing'), 'changefreq' => 'monthly', 'priority' => '0.5'];
            }

            foreach (City::active()->pluck('slug') as $city) {
                $urls[] = ['loc' => route('events.index', ['city' => $city]), 'changefreq' => 'daily', 'priority' => '0.7'];
            }

            foreach (Category::active()->pluck('slug') as $category) {
                $urls[] = ['loc' => route('events.index', ['category' => $category]), 'changefreq' => 'daily', 'priority' => '0.7'];
            }

            $events = Event::query()
                ->where('visibility', EventVisibility::Public)
                ->where(fn ($query) => $query
                    ->where(fn ($query) => $query->where('status', EventStatus::Published)->where('starts_at', '>', now()))
                    ->orWhere(fn ($query) => $query->whereIn('status', [EventStatus::Ended, EventStatus::Cancelled])->where('starts_at', '>', now()->subMonths(6))))
                ->get(['slug', 'organization_id', 'updated_at', 'status']);

            foreach ($events as $event) {
                $live = $event->status === EventStatus::Published;
                $urls[] = ['loc' => route('events.show', $event->slug), 'lastmod' => $event->updated_at->toAtomString(), 'changefreq' => $live ? 'daily' : 'monthly', 'priority' => $live ? '0.8' : '0.3'];
            }

            foreach (Organization::whereIn('id', $events->pluck('organization_id')->unique())->get(['id', 'slug', 'updated_at']) as $organization) {
                $urls[] = ['loc' => route('organizers.show', $organization), 'lastmod' => $organization->updated_at->toAtomString(), 'changefreq' => 'weekly', 'priority' => '0.5'];
            }

            return view('sitemap', ['urls' => $urls])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
