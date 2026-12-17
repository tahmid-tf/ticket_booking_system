<?php

namespace Tests\Feature\Organizer;

use App\Enums\OrganizationRole;
use App\Enums\ScanResult;
use App\Models\Event;
use App\Models\Organization;
use App\Models\ScanLog;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScannerAccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->organization = Organization::factory()->onboarded()->withMember(OrganizationRole::Owner, $this->owner)->create(['slug' => 'dhaka-live']);
    }

    public function test_the_first_click_creates_six_scanner_logins_and_later_clicks_add_one(): void
    {
        $this->actingAs($this->owner)->post(route('organizer.team.scanners.store'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('scanner_logins', fn (array $logins) => count($logins) === 6);

        $accounts = $this->organization->scannerAccounts()->orderBy('id')->get();
        $this->assertCount(6, $accounts);
        $this->assertSame('scanner1.dhaka-live@scanner.local', $accounts->first()->email);
        $this->assertSame(6, $this->organization->members()->wherePivot('role', OrganizationRole::Scanner->value)->count());

        $this->post(route('organizer.team.scanners.store'))->assertSessionHas('scanner_logins', fn (array $logins) => count($logins) === 1);
        $this->assertSame('scanner7.dhaka-live@scanner.local', $this->organization->scannerAccounts()->latest('id')->first()->email);
    }

    public function test_the_shown_password_signs_the_scanner_in_to_check_in(): void
    {
        $login = $this->actingAs($this->owner)->post(route('organizer.team.scanners.store'))->getSession()->get('scanner_logins')[0];
        $this->get(route('organizer.team'))->assertInertia(fn (Assert $page) => $page->where('scannerAccounts.0.password', $login['password']));
        auth()->logout();

        $this->post(route('login.store'), ['login' => $login['email'], 'password' => $login['password']])
            ->assertRedirect(route('organizer.scanner-dashboard'));
        $this->get(route('organizer.scanner-dashboard'))->assertOk();
    }

    public function test_owner_renames_and_changes_phone_but_the_login_email_stays(): void
    {
        $account = $this->scannerAccount();

        $this->actingAs($this->owner)->patch(route('organizer.team.accounts.update', $account->id), ['name' => 'Rahim', 'phone' => '01812 345678', 'email' => 'new@example.com'])
            ->assertSessionHasNoErrors();

        $account->refresh();
        $this->assertSame('Rahim', $account->name);
        $this->assertSame('+8801812345678', $account->phone);
        $this->assertSame('scanner1.dhaka-live@scanner.local', $account->email);

        $this->patch(route('organizer.team.accounts.update', $account->id), ['name' => 'Rahim', 'phone' => '12345'])->assertSessionHasErrors('phone');
        User::factory()->create(['phone' => '+8801912345678']);
        $this->patch(route('organizer.team.accounts.update', $account->id), ['name' => 'Rahim', 'phone' => '01912345678'])->assertSessionHasErrors('phone');
    }

    public function test_owner_sets_a_new_password(): void
    {
        $account = $this->scannerAccount();

        $this->actingAs($this->owner)->put(route('organizer.team.accounts.password', $account->id), ['password' => 'gate-pass-42'])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('gate-pass-42', $account->fresh()->password));
        $this->get(route('organizer.team'))->assertInertia(fn (Assert $page) => $page->where('scannerAccounts.0.password', 'gate-pass-42'));
        $this->put(route('organizer.team.accounts.password', $account->id), ['password' => 'short'])->assertSessionHasErrors('password');
    }

    public function test_deleting_keeps_the_account_so_it_can_be_restored(): void
    {
        $account = $this->scannerAccount();

        $this->actingAs($this->owner)->delete(route('organizer.team.accounts.destroy', $account->id))->assertSessionHasNoErrors();

        $this->assertSoftDeleted($account);
        $this->actingAs($this->owner)->get(route('organizer.team'))
            ->assertInertia(fn (Assert $page) => $page->where('scannerAccounts.0.deleted_at', fn ($deletedAt) => $deletedAt !== null));

        $this->post(route('organizer.team.accounts.restore', $account->id))->assertSessionHasNoErrors();
        $this->assertNotSoftDeleted($account);
    }

    public function test_a_deleted_scanner_can_no_longer_sign_in(): void
    {
        $account = $this->scannerAccount(password: 'gate-pass-42');
        $account->delete();

        $this->post(route('login.store'), ['login' => $account->email, 'password' => 'gate-pass-42']);

        $this->assertGuest();
    }

    public function test_a_frozen_scanner_is_signed_out_and_cannot_sign_in_until_unfrozen(): void
    {
        $account = $this->scannerAccount(password: 'gate-pass-42');

        $this->actingAs($account)->get(route('organizer.check-in.index'))->assertOk();
        $account->forceFill(['frozen_at' => now()])->save();
        $this->get(route('organizer.check-in.index'))->assertRedirect(route('login'));
        $this->assertGuest();
        $account->forceFill(['frozen_at' => null])->save();

        $this->actingAs($this->owner)->post(route('organizer.team.accounts.freeze', $account->id))->assertSessionHasNoErrors();
        $this->assertTrue($account->fresh()->isFrozen());
        auth()->logout();

        $this->post(route('login.store'), ['login' => $account->email, 'password' => 'gate-pass-42'])->assertSessionHasErrors('login');
        $this->assertGuest();

        $this->actingAs($this->owner)->delete(route('organizer.team.accounts.unfreeze', $account->id))->assertSessionHasNoErrors();
        auth()->logout();
        $this->post(route('login.store'), ['login' => $account->email, 'password' => 'gate-pass-42'])->assertRedirect(route('organizer.scanner-dashboard'));
    }

    public function test_scanner_accounts_are_not_removed_or_re_roled_through_the_member_actions(): void
    {
        $account = $this->scannerAccount();

        $this->actingAs($this->owner)->delete(route('organizer.team.members.destroy', $account))->assertNotFound();
        $this->patch(route('organizer.team.members.update', $account), ['role' => 'owner'])->assertNotFound();

        $this->assertSame(OrganizationRole::Scanner, $account->fresh()->roleIn($this->organization));
    }

    public function test_only_owners_manage_scanner_accounts(): void
    {
        $account = $this->scannerAccount();
        $manager = User::factory()->create();
        $this->organization->members()->attach($manager, ['role' => OrganizationRole::Manager]);

        $this->actingAs($manager)->get(route('organizer.team'))->assertInertia(fn (Assert $page) => $page->where('scannerAccounts.0.password', null));

        $this->actingAs($manager)->post(route('organizer.team.scanners.store'))->assertForbidden();
        $this->put(route('organizer.team.accounts.password', $account->id), ['password' => 'gate-pass-42'])->assertForbidden();
        $this->delete(route('organizer.team.accounts.destroy', $account->id))->assertForbidden();
        $this->post(route('organizer.team.accounts.freeze', $account->id))->assertForbidden();
    }

    public function test_another_organizers_scanner_accounts_cannot_be_touched(): void
    {
        $otherOwner = User::factory()->create();
        $other = Organization::factory()->onboarded()->withMember(OrganizationRole::Owner, $otherOwner)->create();
        $this->actingAs($otherOwner)->post(route('organizer.team.scanners.store'));
        $theirs = $other->scannerAccounts()->first();

        $this->actingAs($this->owner)->delete(route('organizer.team.accounts.destroy', $theirs->id))->assertNotFound();
        $this->put(route('organizer.team.accounts.password', $theirs->id), ['password' => 'gate-pass-42'])->assertNotFound();
        $this->assertNotSoftDeleted($theirs);
    }

    public function test_owner_assigns_scanners_to_an_event_and_the_team_page_shows_it(): void
    {
        $account = $this->scannerAccount();
        $event = Event::factory()->published()->for($this->organization)->create(['title' => 'Dhaka Night', 'starts_at' => now()->addWeek()]);

        $this->actingAs($this->owner)->get(route('organizer.scanner-assignments.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('organizer/scanner-assignments')->where('events.0.title', 'Dhaka Night')->where('scanners.0.id', $account->id)->where('canManage', true));

        $this->put(route('organizer.scanner-assignments.update', $event->ulid), ['scanner_ids' => [$account->id]])->assertSessionHasNoErrors();
        $this->assertTrue($event->scanners()->whereKey($account->id)->exists());

        $this->get(route('organizer.team'))
            ->assertInertia(fn (Assert $page) => $page->where('scannerAccounts.0.events.0.title', 'Dhaka Night'));

        $this->put(route('organizer.scanner-assignments.update', $event->ulid), ['scanner_ids' => []])->assertSessionHasNoErrors();
        $this->assertFalse($event->scanners()->exists());
    }

    public function test_manager_sees_scanner_assignments_but_cannot_change_them(): void
    {
        $account = $this->scannerAccount();
        $event = Event::factory()->published()->for($this->organization)->create(['starts_at' => now()->addWeek()]);
        $manager = User::factory()->create();
        $this->organization->members()->attach($manager, ['role' => OrganizationRole::Manager]);

        $this->actingAs($manager)->get(route('organizer.scanner-assignments.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

        $this->put(route('organizer.scanner-assignments.update', $event->ulid), ['scanner_ids' => [$account->id]])->assertForbidden();
        $this->assertFalse($event->scanners()->exists());
    }

    public function test_a_scanner_works_only_one_event_until_it_ends(): void
    {
        $account = $this->scannerAccount();
        $dhaka = Event::factory()->published()->for($this->organization)->create(['title' => 'Dhaka Night', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(4)]);
        $jazz = Event::factory()->published()->for($this->organization)->create(['starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4)]);
        $dhaka->scanners()->attach($account);

        $this->actingAs($this->owner)->put(route('organizer.scanner-assignments.update', $jazz->ulid), ['scanner_ids' => [$account->id]])
            ->assertSessionHasErrors(['scanner_ids' => 'Scanner 1 already works at Dhaka Night. Remove them there first.']);
        $this->assertFalse($jazz->scanners()->exists());

        $this->put(route('organizer.scanner-assignments.update', $dhaka->ulid), ['scanner_ids' => [$account->id]])->assertSessionHasNoErrors();

        $this->travelTo($dhaka->ends_at->addMinute());
        $this->put(route('organizer.scanner-assignments.update', $jazz->ulid), ['scanner_ids' => [$account->id]])->assertSessionHasNoErrors();
        $this->assertTrue($jazz->scanners()->whereKey($account->id)->exists());
    }

    public function test_owner_takes_a_scanner_off_one_event(): void
    {
        $account = $this->scannerAccount();
        $event = Event::factory()->published()->for($this->organization)->create();
        $event->scanners()->attach($account);

        $this->actingAs($this->owner)->delete(route('organizer.scanner-assignments.destroy', [$event->ulid, $account->id]))->assertSessionHasNoErrors();
        $this->assertFalse($event->scanners()->exists());

        $this->delete(route('organizer.scanner-assignments.destroy', [$event->ulid, $account->id]))->assertNotFound();
        $otherEvent = Event::factory()->published()->create();
        $this->delete(route('organizer.scanner-assignments.destroy', [$otherEvent->ulid, $account->id]))->assertNotFound();
    }

    public function test_events_list_and_assignments_show_scanners_and_whether_they_are_frozen(): void
    {
        $account = $this->scannerAccount();
        $account->forceFill(['frozen_at' => now()])->save();
        $event = Event::factory()->published()->for($this->organization)->create(['starts_at' => now()->addWeek()]);
        $event->scanners()->attach($account);

        $this->actingAs($this->owner)->get(route('organizer.events.index'))
            ->assertInertia(fn (Assert $page) => $page->where('events.0.scanners.0.name', 'Scanner 1')->where('events.0.scanners.0.frozen', true));
        $this->get(route('organizer.scanner-assignments.index'))
            ->assertInertia(fn (Assert $page) => $page->where('scanners.0.frozen', true));
    }

    public function test_only_this_organizers_scanner_staff_can_be_assigned(): void
    {
        $event = Event::factory()->published()->for($this->organization)->create();
        $finance = User::factory()->create();
        $this->organization->members()->attach($finance, ['role' => OrganizationRole::Finance]);
        $stranger = User::factory()->create();

        $this->actingAs($this->owner)->put(route('organizer.scanner-assignments.update', $event->ulid), ['scanner_ids' => [$finance->id]])->assertSessionHasErrors('scanner_ids.0');
        $this->put(route('organizer.scanner-assignments.update', $event->ulid), ['scanner_ids' => [$stranger->id]])->assertSessionHasErrors('scanner_ids.0');

        $otherEvent = Event::factory()->published()->create();
        $this->put(route('organizer.scanner-assignments.update', $otherEvent->ulid), ['scanner_ids' => []])->assertNotFound();
    }

    public function test_scanners_only_reach_the_events_they_are_assigned_to(): void
    {
        $account = $this->scannerAccount();
        $assigned = Event::factory()->published()->for($this->organization)->create(['title' => 'Assigned']);
        $other = Event::factory()->published()->for($this->organization)->create(['title' => 'Other']);
        $assigned->scanners()->attach($account);

        $this->actingAs($account)->get(route('organizer.check-in.index'))
            ->assertInertia(fn (Assert $page) => $page->has('events', 1)->where('events.0.title', 'Assigned'));
        $this->get(route('organizer.check-in.show', $assigned->ulid))->assertOk();
        $this->get(route('organizer.check-in.show', $other->ulid))->assertForbidden();
        $this->postJson(route('organizer.check-in.scan', $other->ulid), ['code' => 'XX-1'])->assertForbidden();
        $this->get(route('organizer.scanner-assignments.index'))->assertForbidden();
    }

    public function test_scan_history_keeps_the_name_of_who_scanned_at_the_time(): void
    {
        $account = $this->scannerAccount();
        $account->forceFill(['name' => 'Rahim', 'phone' => '+8801812345678'])->save();
        $event = Event::factory()->published()->for($this->organization)->create();
        TicketType::factory()->for($event)->create();

        $log = ScanLog::create([
            'ulid' => strtolower((string) Str::ulid()),
            'event_id' => $event->id,
            'user_id' => $account->id,
            'scanned_code' => 'code',
            'result' => ScanResult::Invalid,
            'scanned_at' => now(),
        ]);
        $account->forceFill(['name' => 'Karim', 'phone' => null])->save();

        $this->assertSame('Rahim', $log->fresh()->scanner_name);
        $this->assertSame('+8801812345678', $log->fresh()->scanner_phone);
    }

    public function test_check_in_history_marks_whether_the_organizer_or_a_scanner_checked_someone_in(): void
    {
        $account = $this->scannerAccount();
        $event = Event::factory()->published()->for($this->organization)->create();
        $event->scanners()->attach($account);

        foreach ([$this->owner, $account] as $index => $user) {
            ScanLog::create([
                'ulid' => strtolower((string) Str::ulid()),
                'event_id' => $event->id,
                'user_id' => $user->id,
                'scanned_code' => 'code',
                'result' => ScanResult::Invalid,
                'scanned_at' => now()->subMinutes(10 - $index),
            ]);
        }

        $scans = $this->actingAs($this->owner)->get(route('organizer.scans.index'))->assertOk()->inertiaProps('scans.data');

        $this->assertSame([['Scanner 1', 'scanner'], [$this->owner->name, 'organizer']], array_map(fn (array $scan) => [$scan['by'], $scan['by_role']], $scans));
    }

    public function test_scanner_dashboard_lists_only_their_events_that_are_still_on(): void
    {
        $account = $this->scannerAccount();
        $tonight = Event::factory()->published()->for($this->organization)->create(['title' => 'Tonight', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHours(3)]);
        $finished = Event::factory()->published()->for($this->organization)->create(['title' => 'Finished', 'starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(2)]);
        $notMine = Event::factory()->published()->for($this->organization)->create(['title' => 'Not mine', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(3)]);
        $tonight->scanners()->attach($account);
        $finished->scanners()->attach($account);

        $this->actingAs($account)->get(route('organizer.dashboard'))->assertRedirect(route('organizer.scanner-dashboard'));
        $this->get(route('organizer.scanner-dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('organizer/scanner-dashboard')->has('events', 1)->where('events.0.title', 'Tonight')->where('events.0.is_live', true));

        $this->actingAs($this->owner)->get(route('organizer.scanner-dashboard'))->assertRedirect(route('organizer.dashboard'));
    }

    private function scannerAccount(string $password = 'password'): User
    {
        $this->actingAs($this->owner)->post(route('organizer.team.scanners.store'));
        $account = $this->organization->scannerAccounts()->orderBy('id')->first();
        $account->forceFill(['password' => $password])->save();
        auth()->logout();

        return $account;
    }
}
