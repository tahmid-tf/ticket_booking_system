<?php

namespace Tests\Feature\Models;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_in_returns_the_users_role_for_each_organization(): void
    {
        $user = User::factory()->create();
        $owned = Organization::factory()->create();
        $scanned = Organization::factory()->create();
        $unrelated = Organization::factory()->create();
        $user->organizations()->attach($owned, ['role' => OrganizationRole::Owner]);
        $user->organizations()->attach($scanned, ['role' => OrganizationRole::Scanner]);

        $this->assertSame(OrganizationRole::Owner, $user->roleIn($owned));
        $this->assertSame(OrganizationRole::Scanner, $user->roleIn($scanned));
        $this->assertNull($user->roleIn($unrelated));
    }
}
