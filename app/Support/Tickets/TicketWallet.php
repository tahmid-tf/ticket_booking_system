<?php

namespace App\Support\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Support\Checkout\CheckoutAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Which tickets belong to the person in front of us. A ticket belongs to the
 * phone number it was issued or transferred to, so it follows the holder, not
 * the account that paid.
 */
final class TicketWallet
{
    private const SESSION_KEY = 'tickets.phones';

    /**
     * Phones proven by OTP in this browser, plus the signed-in user's verified phone.
     *
     * @return list<string>
     */
    public static function phones(Request $request): array
    {
        $phones = $request->session()->get(self::SESSION_KEY, []);
        $user = $request->user();

        if ($user?->phone !== null && $user->phone_verified_at !== null) {
            $phones[] = $user->phone;
        }

        return array_values(array_unique($phones));
    }

    public static function rememberPhone(Request $request, string $phone): void
    {
        $request->session()->put(self::SESSION_KEY, array_values(array_unique([...$request->session()->get(self::SESSION_KEY, []), $phone])));
    }

    /**
     * Live (valid or used) tickets held by this browser's phones, plus tickets
     * from orders just bought in this browser that were not transferred away.
     *
     * @return Builder<Ticket>
     */
    public static function query(Request $request): Builder
    {
        $phones = self::phones($request);
        $orderUlids = $request->session()->get('checkout.orders', []);

        return Ticket::query()
            ->whereIn('status', [TicketStatus::Valid, TicketStatus::Used])
            ->where(function (Builder $query) use ($phones, $orderUlids) {
                $query->whereIn('holder_phone', $phones ?: ['-'])
                    ->orWhereHas('order', fn (Builder $order) => $order->whereIn('ulid', $orderUlids ?: ['-'])->whereColumn('orders.buyer_phone', 'tickets.holder_phone'));
            });
    }

    /**
     * Forget the phones and orders this browser has proven, so My tickets starts over.
     */
    public static function forget(Request $request): void
    {
        $request->session()->forget([self::SESSION_KEY, 'tickets.lookup_phone']);
        CheckoutAccess::forget($request);
    }

    public static function hasTickets(string $phone): bool
    {
        return Ticket::where('holder_phone', $phone)->whereIn('status', [TicketStatus::Valid, TicketStatus::Used])->exists();
    }

    public static function owns(Request $request, Ticket $ticket): bool
    {
        return self::query($request)->whereKey($ticket->id)->exists();
    }
}
