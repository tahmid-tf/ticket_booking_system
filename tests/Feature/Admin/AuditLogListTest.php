<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\AuditLog\Pages\ListAuditLog;
use App\Models\AuditEntry;
use App\Models\Organization;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuditLogListTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    public function test_each_entry_says_in_words_whether_an_admin_or_the_team_made_it(): void
    {
        $organization = Organization::factory()->create();
        $admin = $this->signInAsStaff('admin');
        AuditTrail::record($organization, User::factory()->create(), 'organizer.details.update');
        AuditTrail::record($organization, $admin, 'admin.fees.update', byAdmin: true);

        $byTeam = AuditEntry::where('description', 'organizer.details.update')->sole();
        $byAdmin = AuditEntry::where('description', 'admin.fees.update')->sole();

        Livewire::test(ListAuditLog::class)
            ->assertTableColumnStateSet('by_admin', 'Organization team', $byTeam)
            ->assertTableColumnStateSet('by_admin', 'Platform admin', $byAdmin);
    }
}
