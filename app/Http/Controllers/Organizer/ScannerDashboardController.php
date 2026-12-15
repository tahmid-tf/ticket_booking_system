<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\EventStatus;
use App\Enums\OrganizationRole;
use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Organization;
use App\Models\ScanLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gate staff's home: the events they are assigned to that are still on, and their own check-ins today.
 */
class ScannerDashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        /** @var Organization $organization */
        $organization = $request->attributes->get('organization');
        $user = $request->user();

        if ($user->roleIn($organization) !== OrganizationRole::Scanner) {
            return redirect()->route('organizer.dashboard');
        }

        $events = $organization->events()
            ->whereHas('scanners', fn ($query) => $query->whereKey($user->id))
            ->where('status', EventStatus::Published)
            ->where(fn ($query) => $query->where('ends_at', '>=', now())
                ->orWhere(fn ($query) => $query->whereNull('ends_at')->where('starts_at', '>=', now()->startOfDay())))
            ->with('venue:id,name')
            ->withCount([
                'tickets as tickets_total' => fn ($query) => $query->whereIn('status', [TicketStatus::Valid, TicketStatus::Used]),
                'tickets as checked_in' => fn ($query) => $query->where('status', TicketStatus::Used),
            ])
            ->orderBy('starts_at')
            ->get();

        $startOfToday = CarbonImmutable::now(config('brand.display_timezone'))->startOfDay();
        $myScansToday = ScanLog::query()->where('user_id', $user->id)->where('scanned_at', '>=', $startOfToday);

        return Inertia::render('organizer/scanner-dashboard', [
            'events' => $events->map(fn (Event $event) => [
                'ulid' => $event->ulid,
                'title' => $event->title,
                'starts_at' => $event->starts_at->toIso8601String(),
                'ends_at' => $event->ends_at?->toIso8601String(),
                'venue' => $event->venue?->name,
                'is_live' => $event->starts_at->isPast(),
                'tickets_total' => (int) $event->tickets_total,
                'checked_in' => (int) $event->checked_in,
            ]),
            'stats' => [
                'checked_in_today' => (clone $myScansToday)->where('result', ScanResult::Valid)->count(),
                'scans_today' => $myScansToday->count(),
            ],
        ]);
    }
}
