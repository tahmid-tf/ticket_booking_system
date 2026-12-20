<?php

namespace App\Support\Team;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shared gate logins an organizer creates for scanner staff. The email is only
 * a username (it never receives mail), so it stays fixed while the name and
 * phone change with whoever works the gate.
 */
final class ScannerAccounts
{
    /** How many accounts the first click creates; each later click adds one. */
    public const FIRST_BATCH = 6;

    /**
     * Include deleted accounts when numbering new logins. Their sign-in addresses must
     * remain available if the organizer restores them.
     *
     * @return list<array{name: string, email: string, password: string}>
     */
    public static function generate(Organization $organization): array
    {
        $existing = $organization->scannerAccounts()->withTrashed()->count();
        $count = $existing === 0 ? self::FIRST_BATCH : 1;

        return DB::transaction(function () use ($organization, $existing, $count) {
            $created = [];
            $number = $existing;

            for ($i = 0; $i < $count; $i++) {
                do {
                    $number++;
                    $email = self::email($organization, $number);
                } while (User::withTrashed()->where('email', $email)->exists());

                $password = Str::password(10, symbols: false);
                $user = new User;
                $user->forceFill([
                    'name' => __('Scanner :number', ['number' => $number]),
                    'email' => $email,
                    'password' => $password,
                    'scanner_password' => $password,
                    'locale' => app()->getLocale(),
                    'current_organization_id' => $organization->id,
                    'managed_by_organization_id' => $organization->id,
                ])->save();

                $organization->members()->attach($user->id, ['role' => OrganizationRole::Scanner]);

                $created[] = ['name' => $user->name, 'email' => $email, 'password' => $password];
            }

            return $created;
        });
    }

    public static function email(Organization $organization, int $number): string
    {
        return 'scanner'.$number.'.'.$organization->slug.'@'.config('brand.scanner_email_domain');
    }
}
