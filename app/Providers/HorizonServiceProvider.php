<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        if ($email = config('services.horizon.notify_email')) {
            Horizon::routeMailNotificationsTo($email);
        }
    }

    /**
     * Platform staff only, in every environment (Horizon would otherwise open the dashboard to anyone locally).
     */
    protected function authorization(): void
    {
        $this->gate();

        Horizon::auth(fn ($request) => Gate::forUser($request->user())->check('viewHorizon'));
    }

    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (?User $user = null) => (bool) $user?->hasAnyRole(['super_admin', 'admin']));
    }
}
