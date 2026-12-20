<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ManagesOwnTwoFactor;
use App\Models\PlatformSetting;
use App\Support\Audit\AuditTrail;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Settings → Security: every admin manages their own Google Authenticator
 * here; super admins also decide whether admin staff must use it.
 */
class SecuritySettings extends Page
{
    use ManagesOwnTwoFactor;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $slug = 'security';

    protected static ?int $navigationSort = 20;

    public static function canManagePlatformSecurity(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('Security');
    }

    public function getTitle(): string
    {
        return __('Security');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Google Authenticator'))
                ->icon(Heroicon::OutlinedDevicePhoneMobile)
                ->schema([View::make('filament.two-factor-card')->key('own_two_factor')]),
            Section::make(__('Two-factor sign-in for admin staff'))
                ->visible(fn () => static::canManagePlatformSecurity())
                ->description(__('When on, everyone who opens the admin panel must sign in with a code from an authenticator app as well as their password. Staff who already use two-factor keep using it either way.'))
                ->icon(Heroicon::OutlinedKey)
                ->schema([
                    TextEntry::make('admin_two_factor')
                        ->label(__('Status'))
                        ->hiddenLabel()
                        ->state(fn () => PlatformSetting::adminTwoFactorRequired() ? __('Required') : __('Not required'))
                        ->badge()
                        ->color(fn () => PlatformSetting::adminTwoFactorRequired() ? 'success' : 'danger')
                        ->icon(fn () => PlatformSetting::adminTwoFactorRequired() ? Heroicon::ShieldCheck : Heroicon::ShieldExclamation)
                        ->helperText(fn () => PlatformSetting::adminTwoFactorRequired()
                            ? __('Admin staff without two-factor are sent to set it up before they can open the panel.')
                            : __('Admin staff can open the panel with just a password. Turn this back on as soon as you can.')),
                ])
                ->footerActions([$this->togglePlatformTwoFactorAction()]),
        ]);
    }

    /**
     * Change the sign-in requirement for all admin staff and log who changed it. Each
     * person's existing authenticator setup stays in place.
     */
    public function togglePlatformTwoFactorAction(): Action
    {
        return Action::make('togglePlatformTwoFactor')
            ->label(fn () => PlatformSetting::adminTwoFactorRequired() ? __('Stop requiring two-factor') : __('Require two-factor'))
            ->color(fn () => PlatformSetting::adminTwoFactorRequired() ? 'danger' : 'primary')
            ->requiresConfirmation()
            ->modalHeading(fn () => PlatformSetting::adminTwoFactorRequired() ? __('Stop requiring two-factor?') : __('Require two-factor?'))
            ->modalDescription(fn () => PlatformSetting::adminTwoFactorRequired()
                ? __('Anyone who learns an admin password could then open the admin panel. This change is recorded in the audit log.')
                : __('Admin staff without two-factor will have to set it up the next time they open the panel.'))
            ->authorize(fn () => static::canManagePlatformSecurity())
            ->action(function (): void {
                $required = ! PlatformSetting::adminTwoFactorRequired();
                PlatformSetting::put(PlatformSetting::ADMIN_TWO_FACTOR_REQUIRED, $required);
                AuditTrail::recordPlatform(auth()->user(), $required ? 'admin.security.two_factor_required' : 'admin.security.two_factor_not_required');

                Notification::make()
                    ->title($required ? __('Two-factor is now required for admin staff.') : __('Two-factor is no longer required for admin staff.'))
                    ->{$required ? 'success' : 'warning'}()
                    ->send();
            });
    }
}
