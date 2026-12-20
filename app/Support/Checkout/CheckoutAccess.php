<?php

namespace App\Support\Checkout;

use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Guests check out without an account, so an order is reachable from the
 * browser session that started it, or by the signed-in buyer who owns it.
 */
final class CheckoutAccess
{
    private const SESSION_KEY = 'checkout.orders';

    private const VERIFIED_PHONES = 'checkout.verified_phones';

    /**
     * Keep at most twenty distinct order references in the browser session so guests can
     * return to checkout without an account.
     */
    public static function grant(Request $request, Order $order): void
    {
        $orders = array_slice(array_unique([...$request->session()->get(self::SESSION_KEY, []), $order->ulid]), -20);

        $request->session()->put(self::SESSION_KEY, $orders);
    }

    public static function allows(Request $request, Order $order): bool
    {
        return ($order->user_id !== null && $request->user()?->id === $order->user_id)
            || in_array($order->ulid, $request->session()->get(self::SESSION_KEY, []), true);
    }

    public static function authorize(Request $request, Order $order): void
    {
        abort_unless(self::allows($request, $order), 404);
    }

    /**
     * Drop every order and phone this browser was trusted with.
     */
    public static function forget(Request $request): void
    {
        $request->session()->forget([self::SESSION_KEY, self::VERIFIED_PHONES]);
    }

    public static function markPhoneVerified(Request $request, string $phone): void
    {
        $request->session()->put(self::VERIFIED_PHONES, array_values(array_unique([...$request->session()->get(self::VERIFIED_PHONES, []), $phone])));
    }

    /**
     * A phone counts as verified when it was confirmed by OTP in this session,
     * or it is the signed-in buyer's own verified number.
     */
    public static function phoneVerified(Request $request, ?string $phone): bool
    {
        if ($phone === null) {
            return false;
        }

        $user = $request->user();

        return ($user !== null && $user->phone === $phone && $user->phone_verified_at !== null)
            || in_array($phone, $request->session()->get(self::VERIFIED_PHONES, []), true);
    }
}
