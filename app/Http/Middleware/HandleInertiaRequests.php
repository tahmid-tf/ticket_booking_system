<?php

namespace App\Http\Middleware;

use App\Models\Page;
use App\Models\User;
use App\Support\Admin\AdminMode;
use App\Support\Admin\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'brand' => [
                'name' => config('brand.name'),
                'tagline' => __(config('brand.tagline')),
                'support_email' => config('brand.support.email'),
                'support_phone' => config('brand.support.phone'),
            ],
            'auth' => [
                'user' => $user ? [
                    ...$user->only('id', 'name', 'email'),
                    'phone_verified' => $user->hasVerifiedPhone(),
                    'two_factor' => $user->hasTwoFactorEnabled(),
                    'is_admin' => $user->hasAnyRole(User::ADMIN_ROLES),
                    'has_organization' => app(AdminMode::class)->isActive($user) || $user->organizations()->exists(),
                ] : null,
            ],
            // Live updates over Reverb; pages poll instead when this is off.
            'realtime' => config('broadcasting.default') === 'reverb',
            'show_pricing' => config('features.public_pricing'),
            'impersonating' => fn () => $user && session()->has(Impersonation::SESSION_KEY) ? ['name' => $user->name] : null,
            'footer_pages' => fn () => array_map(fn (array $page) => [
                'slug' => $page['slug'],
                'title' => app()->getLocale() === 'bn' && filled($page['title_bn']) ? $page['title_bn'] : $page['title'],
            ], Page::footerLinks()),
            'locale' => app()->getLocale(),
            'locales' => config('brand.locales'),
            'translations' => fn () => $this->translations(app()->getLocale()),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }

    /**
     * Return an empty dictionary when this locale has no JSON file. The frontend then
     * displays each original translation key.
     *
     * @return array<string, string>
     */
    protected function translations(string $locale): array
    {
        $path = lang_path("{$locale}.json");

        return File::exists($path) ? (array) File::json($path) : [];
    }
}
