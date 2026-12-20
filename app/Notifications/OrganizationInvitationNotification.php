<?php

namespace App\Notifications;

use App\Models\OrganizationInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email the invitation link so the recipient can review the organization and join its
 * team.
 */
class OrganizationInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(public OrganizationInvitation $invitation, public string $url) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $organization = $this->invitation->organization->name;

        return (new MailMessage)
            ->subject(__('You are invited to join :organization', ['organization' => $organization]))
            ->greeting(__('Hello!'))
            ->line(__(':inviter invited you to join :organization on :brand as :role.', [
                'inviter' => $this->invitation->inviter?->name ?? $organization,
                'organization' => $organization,
                'brand' => config('brand.name'),
                'role' => __(ucfirst($this->invitation->role->value)),
            ]))
            ->action(__('Accept invitation'), $this->url)
            ->line(__('This invitation expires in :days days.', ['days' => OrganizationInvitation::VALID_DAYS]));
    }
}
