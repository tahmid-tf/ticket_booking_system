<?php

namespace App\Http\Controllers;

use App\Jobs\DeliverTickets;
use App\Models\Ticket;
use App\Rules\BangladeshPhone;
use App\Support\Checkout\CheckoutException;
use App\Support\PhoneNumber;
use App\Support\PhoneOtp;
use App\Support\Tickets\TicketTransferrer;
use App\Support\Tickets\TicketWallet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * What a holder can do with their tickets: find them by phone, resend them,
 * transfer them. All require proof of the holder's phone.
 */
class TicketActionController extends Controller
{
    private const OTP_PURPOSE = 'tickets';

    public function sendLookupCode(Request $request, PhoneOtp $otp): RedirectResponse
    {
        $phone = PhoneNumber::normalize($request->validate(['phone' => ['required', new BangladeshPhone]])['phone']);

        $otp->send($phone, self::OTP_PURPOSE);
        $request->session()->put('tickets.lookup_phone', $phone);

        return back()->with('success', __('We sent a 6-digit code to your phone.'));
    }

    /**
     * Verify the number saved when the code was sent. On success, add it to the wallet for
     * this browser and clear the pending lookup.
     */
    public function verifyLookupCode(Request $request, PhoneOtp $otp): RedirectResponse
    {
        $code = (string) $request->validate(['code' => ['required', 'digits:6']])['code'];
        $phone = $request->session()->get('tickets.lookup_phone');

        if ($phone === null || ! $otp->verify($phone, self::OTP_PURPOSE, $code)) {
            throw ValidationException::withMessages(['code' => __('That code is not right or has expired.')]);
        }

        TicketWallet::rememberPhone($request, $phone);
        $request->session()->forget('tickets.lookup_phone');

        $response = redirect()->route('tickets.index');

        return TicketWallet::hasTickets($phone)
            ? $response
            : $response->with('info', __('No tickets available for :phone.', ['phone' => PhoneNumber::mask($phone)]));
    }

    public function cancelLookup(Request $request): RedirectResponse
    {
        $request->session()->forget('tickets.lookup_phone');

        return redirect()->route('tickets.index');
    }

    /**
     * Hide every ticket shown in this browser and go back to the phone lookup.
     */
    public function clear(Request $request): RedirectResponse
    {
        TicketWallet::forget($request);

        return redirect()->route('tickets.index');
    }

    public function resend(Request $request, Ticket $ticket): RedirectResponse
    {
        abort_unless(TicketWallet::owns($request, $ticket), 404);

        DeliverTickets::ticket($ticket);

        return back()->with('success', __('Ticket sent again to :phone.', ['phone' => PhoneNumber::mask((string) $ticket->holder_phone)]));
    }

    /**
     * Check current wallet ownership before issuing a replacement to the recipient. The
     * original buyer may have already passed the ticket on.
     */
    public function transfer(Request $request, Ticket $ticket, TicketTransferrer $transferrer): RedirectResponse
    {
        abort_unless(TicketWallet::owns($request, $ticket), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', new BangladeshPhone],
            'email' => ['nullable', 'email:rfc', 'max:190'],
        ]);

        try {
            $transferrer->transfer($ticket, [
                'name' => trim($validated['name']),
                'phone' => PhoneNumber::normalize($validated['phone']),
                'email' => filled($validated['email'] ?? null) ? mb_strtolower(trim($validated['email'])) : null,
            ], $request->user());
        } catch (CheckoutException $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        return redirect()->route('tickets.index')->with('success', __('Ticket sent to :name. Your copy no longer works.', ['name' => trim($validated['name'])]));
    }
}
