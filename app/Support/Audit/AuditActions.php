<?php

namespace App\Support\Audit;

use Illuminate\Support\Str;

/**
 * Plain-language names for every organizer action that changes data, so the
 * audit log reads "Refunded an order" rather than a route name.
 */
final class AuditActions
{
    /**
     * Calls that change nothing worth auditing, or that have their own log.
     *
     * @var list<string>
     */
    public const SKIPPED = [
        'organizer.check-in.scan',
        'organizer.attendees.quote',
        'organizer.map-link',
        'organizer.admin-mode.destroy',
    ];

    /**
     * Saved repeatedly while someone types; one entry per person, item and
     * 10 minutes is enough.
     *
     * @var list<string>
     */
    public const AUTOSAVED = [
        'organizer.events.basics',
        'organizer.events.schedule',
        'organizer.events.tickets',
        'organizer.seat-maps.update',
    ];

    /**
     * Fields never written to the log.
     *
     * @var list<string>
     */
    public const SECRET_FIELDS = ['password', 'password_confirmation', 'current_password', 'token', '_token', '_method', 'account_number', 'trade_licence', 'tin', 'nid_number'];

    public static function label(string $route): string
    {
        return match ($route) {
            'organizer.events.store' => __('Created an event'),
            'organizer.events.basics' => __('Edited event details'),
            'organizer.events.schedule' => __('Edited event date and venue'),
            'organizer.events.tickets' => __('Edited ticket types'),
            'organizer.events.cover' => __('Changed an event cover'),
            'organizer.events.cover.destroy' => __('Removed an event cover'),
            'organizer.events.publish' => __('Published an event'),
            'organizer.events.withdraw' => __('Withdrew an event from review'),
            'organizer.events.duplicate' => __('Duplicated an event'),
            'organizer.events.cancel' => __('Asked to cancel an event'),
            'organizer.events.destroy' => __('Deleted a draft event'),
            'organizer.seat-maps.store' => __('Created a seat map'),
            'organizer.seat-maps.update' => __('Edited a seat map'),
            'organizer.orders.custom.store' => __('Added custom entries'),
            'organizer.orders.refund' => __('Refunded an order'),
            'organizer.orders.tickets.destroy' => __('Deleted a ticket'),
            'organizer.orders.tickets.deletion-requests.store' => __('Asked to delete a ticket'),
            'organizer.deletion-requests.approve' => __('Approved a ticket deletion'),
            'organizer.deletion-requests.reject' => __('Rejected a ticket deletion'),
            'organizer.deleted-tickets.restore' => __('Restored a ticket'),
            'organizer.attendees.message' => __('Messaged attendees'),
            'organizer.promo-codes.toggle' => __('Turned a promo code on or off'),
            'organizer.check-in.gates.store' => __('Added an entry gate'),
            'organizer.check-in.gates.update' => __('Edited an entry gate'),
            'organizer.check-in.gates.destroy' => __('Removed an entry gate'),
            'organizer.scanner-devices.revoke' => __('Revoked a scanner device'),
            'organizer.scanner-assignments.update' => __('Assigned scanners to an event'),
            'organizer.scanner-assignments.destroy' => __('Removed a scanner from an event'),
            'organizer.details.update' => __('Edited the organizer profile'),
            'organizer.details.verification' => __('Updated verification documents'),
            'organizer.payouts.store' => __('Requested a payout'),
            'organizer.payouts.account.store' => __('Changed payout details'),
            'organizer.billing.plan' => __('Changed the plan'),
            'organizer.billing.scheduled.destroy' => __('Cancelled a scheduled plan change'),
            'organizer.billing.invoices.checkout' => __('Paid an invoice'),
            'organizer.team.invite' => __('Invited a teammate'),
            'organizer.team.invitations.destroy' => __('Cancelled an invitation'),
            'organizer.team.members.update' => __('Changed a teammate\'s role'),
            'organizer.team.members.destroy' => __('Removed a teammate'),
            'organizer.team.scanners.store' => __('Created scanner accounts'),
            'organizer.team.managers.store' => __('Created a manager account'),
            'organizer.team.accounts.update' => __('Edited a staff account'),
            'organizer.team.accounts.password' => __('Set a staff account password'),
            'organizer.team.accounts.freeze' => __('Froze a staff account'),
            'organizer.team.accounts.unfreeze' => __('Unfroze a staff account'),
            'organizer.team.accounts.destroy' => __('Deleted a staff account'),
            'organizer.team.accounts.restore' => __('Restored a staff account'),
            'organizer.manager-access.update' => __('Changed a manager\'s access'),
            'scan.devices.store' => __('Registered a scanner device'),
            'admin.fees.update' => __('Changed fees'),
            'admin.kyc.approve' => __('Approved verification'),
            'admin.kyc.reject' => __('Rejected verification'),
            'admin.payout.paid' => __('Paid out an event'),
            'admin.payout.rejected' => __('Rejected a payout request'),
            'admin.cancellation.confirmed' => __('Confirmed an event cancellation'),
            'admin.cancellation.rejected' => __('Rejected an event cancellation'),
            'admin.balance.adjust' => __('Adjusted the balance'),
            'admin.event.approve' => __('Approved an event'),
            'admin.event.reject' => __('Sent an event back for changes'),
            'admin.event.feature' => __('Featured an event'),
            'admin.event.unfeature' => __('Removed an event from featured'),
            'admin.event.cancel' => __('Cancelled an event'),
            'admin.refund.sent' => __('Marked a refund as sent'),
            'admin.account.two_factor_on' => __('Turned on Google Authenticator for their account'),
            'admin.account.two_factor_off' => __('Turned off Google Authenticator for their account'),
            'admin.security.two_factor_required' => __('Turned on required two-factor for admin staff'),
            'admin.security.two_factor_not_required' => __('Turned off required two-factor for admin staff'),
            'admin.vat.update' => __('Changed the VAT rate'),
            'admin.vat.on' => __('Turned VAT on'),
            'admin.vat.off' => __('Turned VAT off'),
            'admin.vat.remove' => __('Removed a scheduled VAT rate'),
            'admin_mode_started' => __('Opened the organization as admin'),
            'admin_mode_ended' => __('Left the organization'),
            default => Str::of($route)->replace(['organizer.', 'admin.'], '')->replace(['.', '-', '_'], ' ')->ucfirst()->toString(),
        };
    }
}
