<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Http\Middleware\EnsureAdminTwoFactor;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Infolists\Components\Entry;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /**
     * An OKLCH palette of one hue for shades 50 to 950, given as
     * [lightness, chroma] pairs taken from the organizer's design tokens.
     *
     * @param  list<array{float, float}>  $steps
     * @return array<int, string>
     */
    private static function palette(int $hue, array $steps): array
    {
        $shades = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

        return collect($steps)->mapWithKeys(fn (array $step, int $index) => [$shades[$index] => "oklch({$step[0]} {$step[1]} {$hue})"])->all();
    }

    /**
     * Labels Filament makes from field names ("City", "Kyc status") are
     * translated like every written label, so the Bangla admin is complete.
     */
    public function boot(): void
    {
        Field::configureUsing(fn (Field $field) => $field->translateLabel());
        Column::configureUsing(fn (Column $column) => $column->translateLabel());
        Entry::configureUsing(fn (Entry $entry) => $entry->translateLabel());
        BaseFilter::configureUsing(fn (BaseFilter $filter) => $filter->translateLabel());
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->brandName(config('brand.name').' Admin')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            // The organizer panel's palette (resources/css/app.css): its rose
            // primary and its cool neutral grays, so both panels look alike.
            ->colors([
                // 600 is the organizer's light-mode primary, 500 its dark-mode one.
                'primary' => self::palette(13, [[0.97, 0.015], [0.94, 0.03], [0.89, 0.06], [0.81, 0.11], [0.72, 0.17], [0.66, 0.2], [0.59, 0.22], [0.51, 0.2], [0.44, 0.17], [0.38, 0.14], [0.26, 0.1]]),
                // 100 is --muted, 200 --border, 500 --muted-foreground; 700 to 950 are the dark border, muted, card and background.
                'gray' => self::palette(260, [[0.985, 0.002], [0.96, 0.005], [0.91, 0.005], [0.86, 0.008], [0.7, 0.01], [0.5, 0.015], [0.42, 0.015], [0.3, 0.01], [0.26, 0.01], [0.2, 0.01], [0.16, 0.01]]),
            ])
            ->font('Inter')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2rem')
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => view('filament.admin-identity'))
            // The organizer panel's header: page title on the left, light/dark button beside the profile.
            ->renderHook(PanelsRenderHook::HEAD_START, fn () => view('filament.theme-sync'))
            ->renderHook(PanelsRenderHook::TOPBAR_START, fn () => view('filament.topbar-title'))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn () => view('filament.locale-switcher').view('filament.theme-toggle'))
            // Your own password and two-factor (Google Authenticator) live on the shared account page.
            ->userMenuItems([
                Action::make('accountSecurity')
                    ->label(fn () => __('Account security'))
                    ->icon(Heroicon::OutlinedKey)
                    ->url(fn () => route('settings.security')),
            ])
            ->navigationGroups([
                // Always open, like the organizer panel's single list.
                NavigationGroup::make(fn () => __('Organizations'))->collapsible(false),
                NavigationGroup::make(fn () => __('Money'))->collapsible(false),
                NavigationGroup::make(fn () => __('Site content'))->collapsible(false),
                NavigationGroup::make(fn () => __('Settings'))->collapsible(false),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                SecurityHeaders::class,
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                // The language picked with the header button, as in the rest of the site.
                SetLocale::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            // No panel login page: staff sign in through the app's login, so phone
            // verification and two-factor authentication apply. 2FA is required here unless
            // a super admin turns that off in Settings → Security.
            ->authMiddleware([
                Authenticate::class,
                EnsureAdminTwoFactor::class,
            ]);
    }
}
