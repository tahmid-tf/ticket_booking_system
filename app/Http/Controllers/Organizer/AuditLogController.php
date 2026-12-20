<?php

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Support\Audit\AuditEntries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every change made in this organization, by the team or by a platform admin.
 */
class AuditLogController extends Controller
{
    /**
     * Limit the audit trail to this organization before filtering changes by team member or
     * platform admin.
     */
    public function __invoke(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('manageTeam', $organization);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'who' => ['nullable', 'in:admin,team'],
        ]);

        $entries = AuditEntries::query()
            ->where('organization_id', $organization->id)
            ->when(($filters['who'] ?? null) === 'admin', fn (Builder $query) => $query->where('properties->by_admin', true))
            ->when(($filters['who'] ?? null) === 'team', fn (Builder $query) => $query->where('properties->by_admin', false))
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $like = '%'.addcslashes(trim($search), '%_\\').'%';
                $query->where(fn (Builder $query) => $query->where('properties->actor', 'like', $like)
                    ->orWhere('properties->subject', 'like', $like)
                    ->orWhere('description', 'like', $like));
            })
            ->with('causer:id,name')
            ->latest('updated_at')
            ->latest('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn ($activity) => AuditEntries::present($activity));

        return Inertia::render('organizer/audit-log', [
            'entries' => $entries,
            'filters' => ['search' => $filters['search'] ?? '', 'who' => $filters['who'] ?? ''],
        ]);
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
