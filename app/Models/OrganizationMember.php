<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Store a user's role and granted permissions for one organization. The same user can
 * have different access on another team.
 */
class OrganizationMember extends Pivot
{
    protected $table = 'organization_user';

    public $incrementing = true;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => OrganizationRole::class,
            'permissions' => 'array',
        ];
    }
}
