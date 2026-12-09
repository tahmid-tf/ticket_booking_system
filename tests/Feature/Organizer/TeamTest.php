<?php

namespace Tests\Feature\Organizer;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\SmsLog;
use App\Models\User;
use App\Notifications\OrganizationInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_invites_by_email(): void
    {
        Notification::fake();
        [$owner, $organization] = $this->organizationWithOwner();

        $this->actingAs($owner)->post(route('organizer.team.invite'), ['contact' => 'Gate@Example.com', 'role' => 'scanner'])
            ->assertSessionHasNoErrors();

        $invitation = $organization->invitations()->sole();
        $this->assertSame('gate@example.com', $invitation->email);
        $this->assertSame(OrganizationRole::Scanner, $invitation->role);
        Notification::assertSentTo(new AnonymousNotifiable, OrganizationInvitationNotification::class,
            fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'gate@example.com');
    }

    public function test_owner_invites_by_phone_over_sms(): void
    {
        [$owner, $organization] = $this->organizationWithOwner();

        $this->actingAs($owner)->post(route('organizer.team.invite'), ['contact' => '01812345678', 'role' => 'manager'])
            ->assertSessionHasNoErrors();

        $this->assertSame('+8801812345678', $organization->invitations()->sole()->phone);
        $sms = SmsLog::sole();
        $this->assertSame('+8801812345678', $sms->to);
        $this->assertSame($organization->id, $sms->organization_id);
        $this->assertStringContainsString('/invitations/', $sms->message);
    }

    public function test_rejects_contacts_that_are_neither_email_nor_mobile(): void
    {
        [$owner] = $this->organizationWithOwner();

        $this->actingAs($owner)->post(route('organizer.team.invite'), ['contact' => 'not-a-contact', 'role' => 'manager'])
            ->assertSessionHasErrors('contact');
    }

    public function test_rejects_inviting_someone_already_on_the_team(): void
    {
        [$owner, $organization] = $this->organizationWithOwner();
        $member = User::factory()->create(['email' => 'manager@example.com']);
        $organization->members()->attach($member, ['role' => OrganizationRole::Manager]);

        $this->actingAs($owner)->post(route('organizer.team.invite'), ['contact' => 'manager@example.com', 'role' => 'finance'])
            ->assertSessionHasErrors('contact');
    }

    public function test_only_owners_can_invite(): void
    {
        $manager = User::factory()->create();
        Organization::factory()->onboarded()->withMember(OrganizationRole::Manager, $manager)->create();

        $this->actingAs($manager)->post(route('organizer.team.invite'), ['contact' => 'x@example.com', 'role' => 'owner'])
            ->assertForbidden();
    }

    public function test_the_invited_person_accepts_and_joins_with_the_role(): void
    {
        [$owner, $organization] = $this->organizationWithOwner();
        $invitee = User::factory()->create(['email' => 'gate@example.com']);
        [$invitation, $token] = OrganizationInvitation::issue($organization, $owner, OrganizationRole::Scanner, 'gate@example.com', null);

        $this->actingAs($invitee)->post(route('invitations.accept', $token))->assertRedirect(route('organizer.dashboard'));

        $this->assertSame(OrganizationRole::Scanner, $invitee->fresh()->roleIn($organization));
        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function test_someone_else_cannot_use_the_invitation(): void
    {
        [$owner, $organization] = $this->organizationWithOwner();
        $stranger = User::factory()->create(['email' => 'stranger@example.com']);
        [, $token] = OrganizationInvitation::issue($organization, $owner, OrganizationRole::Manager, 'gate@example.com', null);

        $this->actingAs($stranger)->post(route('invitations.accept', $token));

        $this->assertFalse($stranger->fresh()->belongsToOrganization($organization));
    }

    public function test_expired_invitations_cannot_be_accepted(): void
    {
        [$owner, $organization] = $this->organizationWithOwner();
        $invitee = User::factory()->create(['email' => 'gate@example.com']);
        [, $token] = OrganizationInvitation::issue($organization, $owner, OrganizationRole::Scanner, 'gate@example.com', null);

        $this->travel(OrganizationInvitation::VALID_DAYS + 1)->days();

        $this->actingAs($invitee)->post(route('invitations.accept', $token))->assertNotFound();
        $this->assertFalse($invitee->fresh()->belongsToOrganization($organization));
    }

    public function test_the_last_owner_cannot_be_demoted_or_removed(): void
    {
        [$owner] = $this->organizationWithOwner();

        $this->actingAs($owner)->patch(route('organizer.team.members.update', $owner), ['role' => 'manager'])
            ->assertSessionHasErrors('member');
        $this->delete(route('organizer.team.members.destroy', $owner))->assertSessionHasErrors('member');
    }

    public function test_owner_changes_a_role_and_removes_a_member(): void
    {
        [$owner, $organization] = $this->organizationWithOwner();
        $member = User::factory()->create();
        $organization->members()->attach($member, ['role' => OrganizationRole::Scanner]);

        $this->actingAs($owner)->patch(route('organizer.team.members.update', $member), ['role' => 'finance']);
        $this->assertSame(OrganizationRole::Finance, $member->fresh()->roleIn($organization));

        $this->delete(route('organizer.team.members.destroy', $member));
        $this->assertFalse($member->fresh()->belongsToOrganization($organization));
    }

    public function test_members_of_another_organization_cannot_be_changed(): void
    {
        [$owner] = $this->organizationWithOwner();
        $outsider = User::factory()->create();
        Organization::factory()->withMember(OrganizationRole::Owner, $outsider)->create();

        $this->actingAs($owner)->delete(route('organizer.team.members.destroy', $outsider))->assertNotFound();
    }

    /**
     * @return array{0: User, 1: Organization}
     */
    private function organizationWithOwner(): array
    {
        $owner = User::factory()->create();
        $organization = Organization::factory()->onboarded()->withMember(OrganizationRole::Owner, $owner)->create();

        return [$owner, $organization];
    }
}
