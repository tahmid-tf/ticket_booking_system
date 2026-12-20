<?php

use App\Http\Controllers\Admin\AdminModeController;
use App\Http\Controllers\Admin\KycDocumentController;
use App\Http\Controllers\Admin\PayoutProofController;
use App\Http\Controllers\Auth\OrganizerRegistrationController;
use App\Http\Controllers\Auth\OtpLoginController;
use App\Http\Controllers\Auth\PhoneVerificationController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\EventController as PublicEventController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\Organizer\AttendeeController;
use App\Http\Controllers\Organizer\AuditLogController;
use App\Http\Controllers\Organizer\BillingController;
use App\Http\Controllers\Organizer\CheckInController;
use App\Http\Controllers\Organizer\CustomEntryController;
use App\Http\Controllers\Organizer\DashboardController;
use App\Http\Controllers\Organizer\EventCancellationController;
use App\Http\Controllers\Organizer\EventController;
use App\Http\Controllers\Organizer\ManagerAccessController;
use App\Http\Controllers\Organizer\MapLinkController;
use App\Http\Controllers\Organizer\OnboardingController;
use App\Http\Controllers\Organizer\OrderController as OrganizerOrderController;
use App\Http\Controllers\Organizer\OrganizationController;
use App\Http\Controllers\Organizer\PayoutController;
use App\Http\Controllers\Organizer\PromoCodeController;
use App\Http\Controllers\Organizer\ScanLogController;
use App\Http\Controllers\Organizer\ScannerAssignmentController;
use App\Http\Controllers\Organizer\ScannerDashboardController;
use App\Http\Controllers\Organizer\SeatMapController;
use App\Http\Controllers\Organizer\TeamController;
use App\Http\Controllers\Organizer\TicketDeletionController;
use App\Http\Controllers\Organizer\TicketDeletionRequestController;
use App\Http\Controllers\OrganizerProfileController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\Payments\PaymentReturnController;
use App\Http\Controllers\Payments\PaymentWebhookController;
use App\Http\Controllers\Payments\SandboxPaymentController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\SeatPickerController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TicketActionController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\WaitingRoomController;
use App\Http\Controllers\Webhooks\BrevoWebhookController;
use App\Http\Middleware\EnsureAdminTwoFactor;
use Illuminate\Support\Facades\Route;

/*
| Public site: discovery, checkout, orders and tickets.
*/

Route::get('/', HomeController::class)->name('home');
Route::get('/events', [PublicEventController::class, 'index'])->name('events.index');
Route::get('/events/{event}', [PublicEventController::class, 'show'])->name('events.show');
Route::get('/organizers/{organization:slug}', [OrganizerProfileController::class, 'show'])->name('organizers.show');
Route::middleware('auth')->group(function () {
    Route::post('/organizers/{organization:slug}/follow', [OrganizerProfileController::class, 'follow'])->name('organizers.follow');
    Route::delete('/organizers/{organization:slug}/follow', [OrganizerProfileController::class, 'unfollow'])->name('organizers.unfollow');
});
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', fn () => response(implode(PHP_EOL, ['User-agent: *', 'Disallow: /organizer', 'Disallow: /admin', 'Disallow: /checkout', 'Disallow: /t/', 'Disallow: /o/', 'Disallow: /scan', '', 'Sitemap: '.route('sitemap'), '']), 200, ['Content-Type' => 'text/plain; charset=UTF-8']))->name('robots');

Route::get('/events/{event}/seats', [SeatPickerController::class, 'show'])->name('events.seats');
Route::get('/events/{event}/queue', [WaitingRoomController::class, 'show'])->name('events.queue');
Route::post('/events/{event}/queue', [WaitingRoomController::class, 'store'])->middleware('throttle:waiting-room')->name('events.queue.join');
Route::get('/events/{event}/queue/status', [WaitingRoomController::class, 'status'])->middleware('throttle:waiting-room-status')->name('events.queue.status');
Route::post('/events/{event}/checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');

Route::prefix('checkout/{order}')->name('checkout.')->controller(CheckoutController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::put('/details', 'updateDetails')->name('details');
    Route::post('/promo', 'applyPromo')->middleware('throttle:10,1')->name('promo');
    Route::delete('/promo', 'removePromo')->name('promo.destroy');
    Route::post('/otp', 'sendOtp')->middleware('throttle:6,1')->name('otp.send');
    Route::post('/otp/verify', 'verifyOtp')->middleware('throttle:10,1')->name('otp.verify');
    Route::post('/pay', 'pay')->middleware('throttle:checkout')->name('pay');
    Route::delete('/', 'cancel')->name('cancel');
});

Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
Route::get('/payments/{payment}/return', PaymentReturnController::class)->name('payments.return');
Route::post('/webhooks/payments/{gateway}', PaymentWebhookController::class)->middleware('throttle:120,1')->name('payments.webhook');
Route::post('/webhooks/brevo', BrevoWebhookController::class)->middleware('throttle:300,1')->name('webhooks.brevo');

Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
Route::controller(TicketActionController::class)->prefix('tickets')->name('tickets.')->group(function () {
    Route::post('/find', 'sendLookupCode')->middleware('throttle:6,1')->name('find.send');
    Route::post('/find/verify', 'verifyLookupCode')->middleware('throttle:10,1')->name('find.verify');
    Route::delete('/find', 'cancelLookup')->name('find.cancel');
    Route::delete('/', 'clear')->name('clear');
    Route::post('/{ticket}/resend', 'resend')->middleware('throttle:3,10')->name('resend');
    Route::post('/{ticket}/transfer', 'transfer')->middleware(['feature:ticket_transfers', 'throttle:10,1'])->name('transfer');
});

// The token in an email or SMS link grants ticket access without signing in.
Route::controller(TicketController::class)->middleware('throttle:60,1')->group(function () {
    Route::get('/t/{ticket}/{token}', 'show')->name('tickets.show');
    Route::get('/t/{ticket}/{token}/pdf', 'pdf')->name('tickets.pdf');
    Route::get('/t/{ticket}/{token}/wallet/apple', 'appleWallet')->name('tickets.wallet.apple');
    Route::get('/t/{ticket}/{token}/wallet/google', 'googleWallet')->name('tickets.wallet.google');
    Route::get('/o/{order}/{token}', 'order')->name('orders.tickets');
    Route::get('/o/{order}/{token}/pdf', 'orderPdf')->name('orders.tickets.pdf');
});
Route::middleware('feature:device_scanner')->group(function () {
    Route::get('/scan', [ScanController::class, 'show'])->name('scan');
    Route::get('/scan/sign-in', fn () => redirect()->route('scan'))->middleware('auth')->name('scan.setup');
    Route::post('/scan/devices', [ScanController::class, 'register'])->middleware(['auth', 'phone.verified', 'organizer', 'audit', 'throttle:10,1'])->name('scan.devices.store');
});

Route::get('/pricing', [PricingController::class, 'show'])->middleware('feature:public_pricing')->name('pricing');
Route::get('/pages/{page}', [PageController::class, 'show'])->name('pages.show');
Route::post('/impersonate/stop', [ImpersonationController::class, 'stop'])->middleware('auth')->name('impersonate.stop');
Route::post('/pricing/calculate', [PricingController::class, 'calculate'])->middleware(['feature:public_pricing', 'throttle:120,1'])->name('pricing.calculate');

if (! app()->isProduction()) {
    Route::inertia('/styleguide', 'styleguide')->name('styleguide');
}

Route::post('/locale/{locale}', [LocaleController::class, 'update'])->name('locale.update');

/*
| Accounts. Fortify registers login, registration, password reset and the
| two-factor endpoints; these routes add SMS codes and settings pages.
*/

// Signed-in visitors go on to the organizer area, so "Start selling" can always link here.
Route::get('/organizer/register', [OrganizerRegistrationController::class, 'create'])->name('organizer.register');

Route::middleware('guest')->group(function () {
    Route::post('/organizer/register', [OrganizerRegistrationController::class, 'store'])->middleware('throttle:6,1')->name('organizer.register.store');
    Route::post('/login/otp/send', [OtpLoginController::class, 'send'])->middleware('throttle:6,1')->name('otp.send');
    Route::post('/login/otp', [OtpLoginController::class, 'store'])->middleware('throttle:10,1')->name('otp.login');
});

Route::middleware('auth')->group(function () {
    Route::get('/verify-phone', [PhoneVerificationController::class, 'show'])->name('phone.verify');
    Route::put('/verify-phone/number', [PhoneVerificationController::class, 'update'])->middleware('throttle:6,1')->name('phone.verify.number');
    Route::post('/verify-phone/send', [PhoneVerificationController::class, 'send'])->middleware('throttle:6,1')->name('phone.verify.send');
    Route::post('/verify-phone', [PhoneVerificationController::class, 'store'])->middleware('throttle:10,1')->name('phone.verify.store');
});

// Guests pay here too: the reference is a random token, and the page 404s when the sandbox is off.
Route::prefix('payments/sandbox')->name('payments.sandbox.')->group(function () {
    Route::get('/{reference}', [SandboxPaymentController::class, 'show'])->name('show');
    Route::post('/{reference}', [SandboxPaymentController::class, 'complete'])->name('complete');
});

Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');

Route::middleware(['auth', 'phone.verified'])->group(function () {
    Route::get('/settings/profile', [ProfileController::class, 'show'])->name('settings.profile');
    Route::get('/settings/security', [SecurityController::class, 'show'])->middleware('password.confirm-if-set')->name('settings.security');
    Route::post('/settings/password', [SecurityController::class, 'storePassword'])->name('settings.password.store');

    Route::post('/invitations/{token}/accept', [InvitationController::class, 'accept'])->name('invitations.accept');

    Route::prefix('organizer')->name('organizer.')->group(function () {
        Route::get('/onboarding', [OnboardingController::class, 'show'])->name('onboarding');
        Route::post('/onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');

        Route::delete('/admin-mode', [AdminModeController::class, 'destroy'])->name('admin-mode.destroy');

        Route::middleware(['organizer', 'audit'])->group(function () {
            Route::get('/', DashboardController::class)->name('dashboard');
            Route::get('/gate', ScannerDashboardController::class)->name('scanner-dashboard');

            Route::get('/details', [OrganizationController::class, 'edit'])->name('details');
            Route::post('/details', [OrganizationController::class, 'update'])->name('details.update');
            Route::post('/details/verification', [OrganizationController::class, 'updateVerification'])->name('details.verification');

            Route::get('/orders', [OrganizerOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/custom', [CustomEntryController::class, 'create'])->name('orders.custom');
            Route::post('/events/{event:ulid}/custom-entries', [CustomEntryController::class, 'store'])->middleware('throttle:20,1')->name('orders.custom.store');
            Route::get('/orders/{order:ulid}', [OrganizerOrderController::class, 'show'])->name('orders.show');
            Route::delete('/orders/{order:ulid}/tickets/{ticket:ulid}', [TicketDeletionController::class, 'destroy'])->middleware('throttle:30,1')->name('orders.tickets.destroy');
            Route::post('/orders/{order:ulid}/tickets/{ticket:ulid}/deletion-requests', [TicketDeletionRequestController::class, 'store'])->middleware('throttle:30,1')->name('orders.tickets.deletion-requests.store');
            Route::get('/deletion-requests', [TicketDeletionRequestController::class, 'index'])->name('deletion-requests.index');
            Route::post('/deletion-requests/{deletionRequest}/approve', [TicketDeletionRequestController::class, 'approve'])->middleware('throttle:30,1')->name('deletion-requests.approve');
            Route::post('/deletion-requests/{deletionRequest}/reject', [TicketDeletionRequestController::class, 'reject'])->middleware('throttle:30,1')->name('deletion-requests.reject');
            Route::get('/deleted-tickets', [TicketDeletionController::class, 'index'])->name('deleted-tickets.index');
            Route::post('/deleted-tickets/{deletion}/restore', [TicketDeletionController::class, 'restore'])->middleware('throttle:30,1')->name('deleted-tickets.restore');
            Route::post('/orders/{order:ulid}/refund', [OrganizerOrderController::class, 'refund'])->middleware(['feature:refunds', 'throttle:10,1'])->name('orders.refund');

            Route::get('/attendees', [AttendeeController::class, 'index'])->name('attendees.index');
            Route::get('/events/{event:ulid}/attendees.csv', [AttendeeController::class, 'export'])->name('attendees.export');
            Route::get('/events/{event:ulid}/attendees.xlsx', [AttendeeController::class, 'exportExcel'])->name('attendees.export-excel');
            Route::post('/events/{event:ulid}/messages/quote', [AttendeeController::class, 'quote'])->name('attendees.quote');
            Route::post('/events/{event:ulid}/messages', [AttendeeController::class, 'message'])->middleware('throttle:5,10')->name('attendees.message');

            Route::get('/promo-codes', [PromoCodeController::class, 'index'])->name('promo-codes.index');
            Route::post('/promo-codes/{promoCode}/toggle', [PromoCodeController::class, 'toggle'])->name('promo-codes.toggle');

            Route::middleware('feature:organizer_payouts')->group(function () {
                Route::get('/payouts', [PayoutController::class, 'index'])->name('payouts.index');
                Route::post('/payouts/{event:ulid}/request', [PayoutController::class, 'store'])->middleware('throttle:10,10')->name('payouts.store');
                Route::get('/payouts/{event}/calculation', [PayoutController::class, 'calculation'])->name('payouts.calculation');
                Route::get('/payouts/{payout:ulid}/transaction-copy', [PayoutController::class, 'proof'])->name('payouts.proof');
                Route::post('/payouts/account', [PayoutController::class, 'storeAccount'])->middleware('throttle:5,10')->name('payouts.account.store');
                Route::get('/settlements/{settlement:ulid}/statement', [PayoutController::class, 'statement'])->name('settlements.statement');
            });
            Route::get('/team', [TeamController::class, 'index'])->name('team');
            Route::post('/team/invitations', [TeamController::class, 'invite'])->name('team.invite');
            Route::delete('/team/invitations/{invitation}', [TeamController::class, 'destroyInvitation'])->name('team.invitations.destroy');
            Route::patch('/team/members/{member}', [TeamController::class, 'updateMember'])->name('team.members.update');
            Route::delete('/team/members/{member}', [TeamController::class, 'removeMember'])->name('team.members.destroy');
            Route::post('/team/scanners', [TeamController::class, 'generateScanners'])->middleware('throttle:10,1')->name('team.scanners.store');
            Route::get('/manager-access', [ManagerAccessController::class, 'index'])->name('manager-access.index');
            Route::get('/audit-log', AuditLogController::class)->name('audit-log');
            Route::put('/manager-access/{member}', [ManagerAccessController::class, 'update'])->whereNumber('member')->name('manager-access.update');
            Route::post('/team/managers', [TeamController::class, 'storeManager'])->middleware('throttle:10,1')->name('team.managers.store');
            Route::patch('/team/accounts/{account}', [TeamController::class, 'updateAccount'])->whereNumber('account')->name('team.accounts.update');
            Route::put('/team/accounts/{account}/password', [TeamController::class, 'updateAccountPassword'])->whereNumber('account')->name('team.accounts.password');
            Route::post('/team/accounts/{account}/freeze', [TeamController::class, 'freezeAccount'])->whereNumber('account')->name('team.accounts.freeze');
            Route::delete('/team/accounts/{account}/freeze', [TeamController::class, 'unfreezeAccount'])->whereNumber('account')->name('team.accounts.unfreeze');
            Route::delete('/team/accounts/{account}', [TeamController::class, 'destroyAccount'])->whereNumber('account')->name('team.accounts.destroy');
            Route::post('/team/accounts/{account}/restore', [TeamController::class, 'restoreAccount'])->whereNumber('account')->name('team.accounts.restore');
            Route::get('/scanner-assignments', [ScannerAssignmentController::class, 'index'])->name('scanner-assignments.index');
            Route::put('/events/{event:ulid}/scanners', [ScannerAssignmentController::class, 'update'])->name('scanner-assignments.update');
            Route::delete('/events/{event:ulid}/scanners/{scanner}', [ScannerAssignmentController::class, 'destroy'])->whereNumber('scanner')->name('scanner-assignments.destroy');

            Route::get('/events', [EventController::class, 'index'])->name('events.index');
            Route::get('/events/create', [EventController::class, 'create'])->name('events.create');
            Route::post('/events', [EventController::class, 'store'])->name('events.store');
            Route::post('/map-link', MapLinkController::class)->middleware('throttle:30,1')->name('map-link');
            Route::prefix('/events/{event:ulid}')->name('events.')->group(function () {
                Route::get('/edit/{step?}', [EventController::class, 'edit'])->whereIn('step', ['basics', 'schedule', 'tickets', 'publish'])->name('edit');
                Route::put('/basics', [EventController::class, 'updateBasics'])->name('basics');
                Route::post('/cover', [EventController::class, 'updateCover'])->name('cover');
                Route::delete('/cover', [EventController::class, 'destroyCover'])->name('cover.destroy');
                Route::put('/schedule', [EventController::class, 'updateSchedule'])->name('schedule');
                Route::put('/tickets', [EventController::class, 'updateTickets'])->name('tickets');
                Route::post('/publish', [EventController::class, 'publish'])->name('publish');
                Route::post('/withdraw', [EventController::class, 'withdraw'])->name('withdraw');
                Route::post('/duplicate', [EventController::class, 'duplicate'])->name('duplicate');
                // Asks an admin to cancel the event and send its ticket money.
                Route::middleware('feature:organizer_payouts')->group(function () {
                    Route::get('/cancel', [EventCancellationController::class, 'create'])->name('cancellation');
                    Route::post('/cancel', [EventCancellationController::class, 'store'])->middleware('throttle:10,10')->name('cancel');
                });
                Route::delete('/', [EventController::class, 'destroy'])->name('destroy');
            });

            Route::get('/check-in', [CheckInController::class, 'index'])->name('check-in.index');
            Route::get('/check-in-history', [ScanLogController::class, 'index'])->name('scans.index');
            Route::delete('/scanner-devices/{device:ulid}', [CheckInController::class, 'revokeDevice'])->name('scanner-devices.revoke');
            Route::prefix('/events/{event:ulid}/check-in')->name('check-in.')->group(function () {
                Route::get('/', [CheckInController::class, 'show'])->name('show');
                Route::post('/scan', [CheckInController::class, 'scan'])->middleware('throttle:120,1')->name('scan');
                Route::middleware('feature:gates')->group(function () {
                    Route::post('/gates', [CheckInController::class, 'storeGate'])->name('gates.store');
                    Route::put('/gates/{gate}', [CheckInController::class, 'updateGate'])->name('gates.update');
                    Route::delete('/gates/{gate}', [CheckInController::class, 'destroyGate'])->name('gates.destroy');
                });
            });

            Route::get('/venues/{venue}/seat-maps/create', [SeatMapController::class, 'create'])->name('seat-maps.create');
            Route::post('/venues/{venue}/seat-maps', [SeatMapController::class, 'store'])->name('seat-maps.store');
            Route::get('/venues/{venue}/seat-maps/{seatMap}', [SeatMapController::class, 'edit'])->name('seat-maps.edit');
            Route::put('/venues/{venue}/seat-maps/{seatMap}', [SeatMapController::class, 'update'])->name('seat-maps.update');

            Route::middleware('feature:organizer_billing')->group(function () {
                Route::get('/billing', [BillingController::class, 'index'])->name('billing');
                Route::post('/billing/plan', [BillingController::class, 'changePlan'])->name('billing.plan');
                Route::delete('/billing/scheduled-change', [BillingController::class, 'cancelScheduledChange'])->name('billing.scheduled.destroy');
                Route::get('/billing/invoices/{invoice}', [BillingController::class, 'showInvoice'])->name('billing.invoices.show');
                Route::post('/billing/invoices/{invoice}/checkout', [BillingController::class, 'checkout'])->middleware('throttle:10,1')->name('billing.invoices.checkout');
                Route::get('/billing/invoices/{invoice}/return/{gateway}', [BillingController::class, 'handleReturn'])->name('billing.invoices.return');
                Route::get('/billing/invoices/{invoice}/download', [BillingController::class, 'download'])->name('billing.invoices.download');
            });
        });
    });

    Route::get('/admin/payouts/{event}/calculation', [PayoutProofController::class, 'calculation'])
        ->middleware([EnsureAdminTwoFactor::class, 'feature:organizer_payouts'])
        ->name('admin.payouts.calculation');
    Route::get('/admin/payouts/{payout:ulid}/transaction-copy', PayoutProofController::class)
        ->middleware([EnsureAdminTwoFactor::class, 'feature:organizer_payouts'])
        ->name('admin.payouts.proof');
    Route::get('/admin/payouts/{payout:ulid}/statement', [PayoutProofController::class, 'statement'])
        ->middleware([EnsureAdminTwoFactor::class, 'feature:organizer_payouts'])
        ->name('admin.payouts.statement');
    Route::get('/admin/kyc/{organization}/{document}', KycDocumentController::class)
        ->middleware('two-factor')
        ->name('admin.kyc.download');
});
