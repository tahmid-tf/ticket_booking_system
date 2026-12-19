<?php

namespace App\Enums;

/**
 * What an owner can let a manager change. Without any of these a manager only
 * views; owners always have all of them.
 */
enum ManagerPermission: string
{
    case Events = 'events';
    case Refunds = 'refunds';
    case DeleteTickets = 'delete_tickets';
    case MessageAttendees = 'message_attendees';
    case PromoCodes = 'promo_codes';
    case CheckIn = 'check_in';
    case Gates = 'gates';
    case ScannerAssignments = 'scanner_assignments';
    case OrganizationDetails = 'organization_details';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * The permissions an owner can hand out now: Refunds only while refunds are switched on.
     *
     * @return list<self>
     */
    public static function available(): array
    {
        return array_values(array_filter(self::cases(), fn (self $permission) => $permission !== self::Refunds || config('features.refunds')));
    }

    /**
     * The heading this permission is listed under on the Manager access page.
     */
    public function group(): string
    {
        return match ($this) {
            self::Events, self::PromoCodes => __('Events'),
            self::Refunds, self::DeleteTickets, self::MessageAttendees => __('Orders and attendees'),
            self::CheckIn, self::Gates, self::ScannerAssignments => __('Check-in'),
            self::OrganizationDetails => __('Organization'),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Events => __('Events'),
            self::Refunds => __('Refunds'),
            self::DeleteTickets => __('Delete and restore tickets'),
            self::MessageAttendees => __('Message attendees'),
            self::PromoCodes => __('Promo codes'),
            self::CheckIn => __('Scan tickets'),
            self::Gates => __('Gates and scanner devices'),
            self::ScannerAssignments => __('Scanner assignments'),
            self::OrganizationDetails => __('Organizer details'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Events => __('Create, edit, publish, duplicate and cancel events, and edit seat maps.'),
            self::Refunds => __('Refund orders, fully or partly.'),
            self::DeleteTickets => __('Delete tickets straight away, restore them, and answer other managers\' deletion requests.'),
            self::MessageAttendees => __('Send SMS and email to an event\'s attendees.'),
            self::PromoCodes => __('Turn promo codes on and off.'),
            self::CheckIn => __('Check people in at any event, with the scanner or by ticket number.'),
            self::Gates => __('Add and edit entry gates, and revoke scanner devices.'),
            self::ScannerAssignments => __('Choose which scanner staff work each event.'),
            self::OrganizationDetails => __('Edit the public profile and business verification documents.'),
        };
    }
}
