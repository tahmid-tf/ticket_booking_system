<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\EventVisibility;
use App\Models\Organization;
use App\Support\Discovery\EventCatalog;
use App\Support\Seo\PageMeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Show the organizer's public profile and let signed-in visitors follow or unfollow it.
 */
class OrganizerProfileController extends Controller
{
    public function show(Request $request, Organization $organization, EventCatalog $catalog): Response
    {
        abort_unless($organization->hasCompletedOnboarding(), 404);

        $upcoming = $catalog->listed()->where('organization_id', $organization->id)->orderBy('starts_at')->get();
        $pastCount = $organization->events()->where('visibility', EventVisibility::Public)->where('status', EventStatus::Ended)->count();
        $viewer = $request->user();

        return Inertia::render('organizers/show', [
            'organizer' => [
                'slug' => $organization->slug,
                'name' => $organization->name,
                'bio' => $organization->bio,
                'website' => $organization->website,
                'logo_url' => $organization->logoUrl(),
                'verified' => $organization->isVerified(),
                'followers_count' => $organization->followers()->count(),
                'is_following' => $viewer !== null && $organization->followers()->whereKey($viewer->id)->exists(),
                'past_events_count' => $pastCount,
                'member_since' => $organization->created_at->toIso8601String(),
            ],
            'events' => $catalog->cards($upcoming),
        ])->withViewData('meta', PageMeta::make(
            $organization->name.' · '.config('brand.name'),
            $organization->bio ? mb_strimwidth($organization->bio, 0, 160, '…') : __('Upcoming events by :name.', ['name' => $organization->name]),
            image: $organization->logoUrl(),
            type: 'profile',
            index: $upcoming->isNotEmpty() || $pastCount > 0,
            jsonLd: array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => $organization->name,
                'url' => route('organizers.show', $organization),
                'logo' => $organization->logoUrl(),
                'sameAs' => $organization->website ? [$organization->website] : null,
            ]),
        ));
    }

    /**
     * Add the signed-in follower without replacing existing followers. Repeating the
     * request keeps a single membership in the follower list.
     */
    public function follow(Request $request, Organization $organization): RedirectResponse
    {
        abort_unless($organization->hasCompletedOnboarding(), 404);

        $organization->followers()->syncWithoutDetaching([$request->user()->id]);

        return back()->with('success', __('You will hear about new events from :name.', ['name' => $organization->name]));
    }

    public function unfollow(Request $request, Organization $organization): RedirectResponse
    {
        $organization->followers()->detach($request->user()->id);

        return back();
    }
}
