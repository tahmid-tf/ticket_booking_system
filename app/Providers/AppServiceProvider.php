<?php

namespace App\Providers;

use App\Listeners\CheckApplicationHealth;
use App\Models\Order;
use App\Models\User;
use App\Support\Admin\AdminMode;
use App\Support\Billing\FeeCalculator;
use App\Support\Payments\PaymentManager;
use App\Support\Sms\SmsManager;
use App\Support\Tickets\Wallet\AppleWalletPass;
use App\Support\Tickets\Wallet\GoogleWalletPass;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SmsManager::class, fn ($app) => new SmsManager($app));
        $this->app->scoped(FeeCalculator::class, fn () => FeeCalculator::fromDatabase());
        $this->app->scoped(AdminMode::class);
        $this->app->singleton(PaymentManager::class, fn ($app) => new PaymentManager($app));
        $this->app->bind(AppleWalletPass::class, fn ($app) => new AppleWalletPass($app['config']->get('services.apple_wallet')));
        $this->app->bind(GoogleWalletPass::class, fn ($app) => new GoogleWalletPass($app['config']->get('services.google_wallet')));
    }

    public function boot(): void
    {
        // Catch N+1 queries and fields silently dropped by $fillable while developing and testing.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        Event::listen(DiagnosingHealth::class, CheckApplicationHealth::class);

        // Super admins pass every policy check.
        Gate::before(fn (User $user) => $user->hasRole('super_admin') ? true : null);

        Event::listen(TwoFactorAuthenticationConfirmed::class, fn ($event) => activity('security')
            ->causedBy($event->user)->performedOn($event->user)->log('two_factor_enabled'));

        Event::listen(TwoFactorAuthenticationDisabled::class, fn ($event) => activity('security')
            ->causedBy($event->user)->performedOn($event->user)->log('two_factor_disabled'));

        // Holding tickets and starting payments: generous for people, tight for bots.
        RateLimiter::for('checkout', fn (Request $request) => array_filter([
            Limit::perMinute(20)->by('checkout-ip:'.$request->ip()),
            Limit::perMinute(10)->by('checkout-session:'.$request->session()->getId()),
            (($order = $request->route('order')) instanceof Order && $order->buyer_phone !== null) ? Limit::perMinute(10)->by('checkout-phone:'.$order->buyer_phone) : null,
        ]));

        RateLimiter::for('waiting-room', fn (Request $request) => [
            Limit::perMinute(10)->by('queue-join-ip:'.$request->ip()),
        ]);

        RateLimiter::for('waiting-room-status', fn (Request $request) => [
            Limit::perMinute(30)->by('queue-status:'.$request->session()->getId()),
        ]);
    }
}
