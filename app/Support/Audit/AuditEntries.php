<?php

namespace App\Support\Audit;

use App\Models\AuditEntry as Activity;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reading the audit log, shared by the organization's page and the admin panel.
 */
final class AuditEntries
{
    /**
     * @return Builder<Activity>
     */
    public static function query(): Builder
    {
        return Activity::query()->where('log_name', AuditTrail::LOG_NAME);
    }

    /**
     * @return array{id: int, at: string, actor: string, by_admin: bool, action: string, subject: string|null, details: array<string, mixed>, saves: int}
     */
    public static function present(Activity $activity): array
    {
        $properties = $activity->properties;

        return [
            'id' => $activity->id,
            'at' => ($activity->updated_at ?? $activity->created_at)->toIso8601String(),
            'actor' => $activity->causer?->name ?? $properties['actor'] ?? __('System'),
            'by_admin' => (bool) ($properties['by_admin'] ?? false),
            'action' => AuditActions::label($activity->description),
            'subject' => $properties['subject'] ?? null,
            'details' => (array) ($properties['details'] ?? []),
            'saves' => (int) ($properties['saves'] ?? 1),
        ];
    }
}
