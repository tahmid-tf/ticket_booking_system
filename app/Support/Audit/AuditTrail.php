<?php

namespace App\Support\Audit;

use App\Models\AuditEntry as Activity;
use App\Models\Organization;
use App\Models\User;
use App\Support\Admin\AdminMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Writes the audit log both the organization and the admin panel read: who
 * changed what, in which organization, and whether a platform admin did it.
 */
final class AuditTrail
{
    public const LOG_NAME = 'audit';

    /** Longest value kept for one field. */
    private const MAX_VALUE_LENGTH = 300;

    /**
     * @param  array<string, mixed>  $details  what was submitted, before secrets are removed
     */
    /**
     * A platform-wide change made in the admin panel (no organization), e.g.
     * a security setting. It shows in the admin audit log only.
     */
    public static function recordPlatform(User $user, string $action, array $details = []): Activity
    {
        $activity = activity(self::LOG_NAME)
            ->causedBy($user)
            ->withProperties([
                'action' => $action,
                'by_admin' => true,
                'actor' => $user->name,
                'subject' => null,
                'details' => self::clean($details),
                'ip' => request()?->ip(),
            ])
            ->log($action);

        return Activity::find($activity->id) ?? $activity;
    }

    public static function record(Organization $organization, ?User $user, string $action, ?Model $subject = null, array $details = [], ?bool $byAdmin = null): Activity
    {
        $byAdmin ??= $user !== null && app(AdminMode::class)->actsOn($user, $organization);
        $properties = [
            'action' => $action,
            'by_admin' => $byAdmin,
            'actor' => $user?->name,
            'subject' => $subject ? self::describe($subject) : null,
            'details' => self::clean($details),
            'ip' => request()?->ip(),
        ];

        if (in_array($action, AuditActions::AUTOSAVED, true) && ($recent = self::recentAutosave($organization, $user, $action, $subject)) !== null) {
            $recent->properties = $properties + ['saves' => (int) ($recent->properties['saves'] ?? 1) + 1];
            $recent->updated_at = now();
            $recent->save();

            return $recent;
        }

        $logger = activity(self::LOG_NAME)->withProperties($properties)
            ->tap(fn ($activity) => $activity->organization_id = $organization->id);

        if ($user !== null) {
            $logger->causedBy($user);
        }

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        $activity = $logger->log($action);

        return Activity::find($activity->id) ?? $activity;
    }

    /**
     * Group edits made within ten minutes only when the organization, editor, action and
     * affected record all match.
     */
    private static function recentAutosave(Organization $organization, ?User $user, string $action, ?Model $subject): ?Activity
    {
        return Activity::where('log_name', self::LOG_NAME)
            ->where('organization_id', $organization->id)
            ->where('description', $action)
            ->where('causer_id', $user?->id)
            ->where('subject_type', $subject?->getMorphClass())
            ->where('subject_id', $subject?->getKey())
            ->where('updated_at', '>=', now()->subMinutes(10))
            ->latest('id')
            ->first();
    }

    /**
     * A short name for the changed item, kept even if it is later deleted.
     */
    private static function describe(Model $subject): string
    {
        foreach (['title', 'reference', 'name', 'number', 'code', 'label', 'email'] as $attribute) {
            if (filled($subject->getAttribute($attribute))) {
                return (string) $subject->getAttribute($attribute);
            }
        }

        return class_basename($subject).' #'.$subject->getKey();
    }

    /**
     * Remove secret fields at every level before logging. Keep file names for reviewers and
     * limit the length of recorded values.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private static function clean(array $details): array
    {
        $details = Arr::except($details, AuditActions::SECRET_FIELDS);

        return array_map(function ($value) {
            if ($value instanceof UploadedFile) {
                return __('File: :name', ['name' => $value->getClientOriginalName()]);
            }

            if (is_array($value)) {
                $value = json_encode(self::clean($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            if (is_bool($value) || $value === null) {
                return $value;
            }

            return Str::limit((string) $value, self::MAX_VALUE_LENGTH);
        }, $details);
    }
}
