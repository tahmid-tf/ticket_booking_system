<?php

namespace App\Filament\Concerns;

use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;

/**
 * The signed-in admin's own Google Authenticator, set up or turned off from
 * the admin panel (Settings → Security). Like the account page, changes need
 * the password to have been confirmed recently.
 */
trait ManagesOwnTwoFactor
{
    /** idle | password | setup | confirm-off | codes */
    public string $tfaMode = 'idle';

    /** What to do once the password is confirmed: setup | off */
    public string $tfaNext = 'setup';

    public string $tfaPassword = '';

    public string $tfaCode = '';

    /**
     * Show the pairing QR code only during an unfinished setup. Reveal recovery codes only
     * when the admin reaches the recovery step.
     *
     * @return array{enabled: bool, required: bool, hasPassword: bool, qrSvg: ?string, secret: ?string, recoveryCodes: list<string>}
     */
    public function twoFactorState(): array
    {
        $user = $this->twoFactorUser();
        $setup = $this->tfaMode === 'setup' && filled($user->two_factor_secret) && ! $user->hasTwoFactorEnabled();

        return [
            'enabled' => $user->hasTwoFactorEnabled(),
            'required' => PlatformSetting::adminTwoFactorRequired(),
            'hasPassword' => $user->password !== null,
            'qrSvg' => $setup ? $user->twoFactorQrCodeSvg() : null,
            'secret' => $setup ? trim(chunk_split(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), 4, ' ')) : null,
            'recoveryCodes' => $this->tfaMode === 'codes' ? $user->recoveryCodes() : [],
        ];
    }

    /**
     * A second click during setup cancels pairing. Once pairing is complete, the admin can
     * start disabling it only if platform settings allow that.
     */
    public function toggleTwoFactor(): void
    {
        $user = $this->twoFactorUser();
        $this->resetErrorBag();

        if (! $user->hasTwoFactorEnabled()) {
            $this->tfaMode === 'setup' ? $this->cancelTwoFactorSetup() : $this->beginTwoFactor('setup');

            return;
        }

        if (! PlatformSetting::adminTwoFactorRequired()) {
            $this->beginTwoFactor('off');
        }
    }

    public function confirmTwoFactorPassword(): void
    {
        $user = $this->twoFactorUser();
        $this->resetErrorBag();

        if (! Hash::check($this->tfaPassword, (string) $user->password)) {
            $this->addError('tfaPassword', __('The password is incorrect.'));

            return;
        }

        $this->tfaPassword = '';
        session()->passwordConfirmed();
        $this->tfaNext === 'off' ? $this->tfaMode = 'confirm-off' : $this->startTwoFactorSetup();
    }

    /**
     * Replace an unconfirmed setup key and clear the code entered for the previous one. An
     * active authenticator stays paired.
     */
    public function newTwoFactorKey(): void
    {
        $user = $this->twoFactorUser();

        if ($this->tfaMode === 'setup' && ! $user->hasTwoFactorEnabled() && $this->passwordRecentlyConfirmed()) {
            app(EnableTwoFactorAuthentication::class)($user, true);
            $this->tfaCode = '';
            $this->resetErrorBag();
        }
    }

    public function confirmTwoFactor(): void
    {
        $user = $this->twoFactorUser();
        $this->resetErrorBag();

        if ($this->tfaMode !== 'setup' || ! $this->passwordRecentlyConfirmed()) {
            return;
        }

        try {
            app(ConfirmTwoFactorAuthentication::class)($user, preg_replace('/\D/', '', $this->tfaCode));
        } catch (ValidationException) {
            $this->addError('tfaCode', __('That code didn\'t match. Check the app and try the newest code.'));

            return;
        }

        $this->tfaCode = '';
        $this->tfaMode = 'codes';
        AuditTrail::recordPlatform($user, 'admin.account.two_factor_on');
        Notification::make()->title(__('Google Authenticator is on. Sign-in now asks for a code from the app.'))->success()->send();
    }

    public function cancelTwoFactorSetup(): void
    {
        $user = $this->twoFactorUser();

        // Drop the unconfirmed key so a half-finished setup never asks for codes.
        if (! $user->hasTwoFactorEnabled() && filled($user->two_factor_secret)) {
            app(DisableTwoFactorAuthentication::class)($user);
        }

        $this->resetTwoFactorForm();
    }

    /**
     * Check the password timeout and platform requirement again when the admin confirms.
     * Either can change while the dialog is open.
     */
    public function turnOffTwoFactor(): void
    {
        $user = $this->twoFactorUser();

        if ($this->tfaMode !== 'confirm-off' || ! $this->passwordRecentlyConfirmed() || PlatformSetting::adminTwoFactorRequired()) {
            return;
        }

        app(DisableTwoFactorAuthentication::class)($user);
        AuditTrail::recordPlatform($user, 'admin.account.two_factor_off');
        $this->resetTwoFactorForm();
        Notification::make()->title(__('Google Authenticator is off. Sign-in uses the password only.'))->warning()->send();
    }

    public function resetTwoFactorForm(): void
    {
        $this->tfaMode = 'idle';
        $this->tfaPassword = '';
        $this->tfaCode = '';
        $this->resetErrorBag();
    }

    /**
     * Remember whether the admin wants to pair or remove an authenticator so password
     * confirmation can resume the correct step.
     */
    private function beginTwoFactor(string $next): void
    {
        $this->tfaNext = $next;

        if (! $this->passwordRecentlyConfirmed()) {
            $this->tfaMode = 'password';

            return;
        }

        $next === 'off' ? $this->tfaMode = 'confirm-off' : $this->startTwoFactorSetup();
    }

    private function startTwoFactorSetup(): void
    {
        app(EnableTwoFactorAuthentication::class)($this->twoFactorUser());
        $this->tfaCode = '';
        $this->tfaMode = 'setup';
    }

    private function passwordRecentlyConfirmed(): bool
    {
        return time() - (int) session('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800);
    }

    private function twoFactorUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user->fresh();
    }
}
