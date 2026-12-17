{{--
    The signed-in admin's own Google Authenticator: a switch, then an inline
    setup (QR code, key, 6-digit code) or a confirmation to turn it off.
    State and actions live on the page (App\Filament\Concerns\ManagesOwnTwoFactor).
--}}
@php
    $livewire = $getLivewire();
    $state = $livewire->twoFactorState();
    $mode = $livewire->tfaMode;
    $errors = $livewire->getErrorBag();
    $on = $state['enabled'] || $mode === 'setup';
    $locked = $state['enabled'] && $state['required'];
@endphp

<div class="fi-tfa space-y-5">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div class="flex items-start gap-3">
            <span @class([
                'grid size-10 shrink-0 place-items-center rounded-full',
                'bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400' => $state['enabled'],
                'bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400' => ! $state['enabled'],
            ])>
                @if ($state['enabled'])
                    {{ \Filament\Support\generate_icon_html(\Filament\Support\Icons\Heroicon::OutlinedShieldCheck, size: \Filament\Support\Enums\IconSize::Medium) }}
                @else
                    {{ \Filament\Support\generate_icon_html(\Filament\Support\Icons\Heroicon::OutlinedShieldExclamation, size: \Filament\Support\Enums\IconSize::Medium) }}
                @endif
            </span>
            <div>
                <div class="flex items-center gap-2">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Two-step sign-in') }}</p>
                    <span @class([
                        'rounded-full px-2 py-0.5 text-[0.65rem] font-semibold tracking-widest uppercase',
                        'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400' => $state['enabled'],
                        'bg-gray-100 text-gray-600 dark:bg-white/5 dark:text-gray-400' => ! $state['enabled'],
                    ])>{{ $state['enabled'] ? __('On') : __('Off') }}</span>
                </div>
                <p class="mt-1 max-w-prose text-sm leading-relaxed text-gray-500 dark:text-gray-400">
                    {{ $state['enabled']
                        ? __('You enter a 6-digit code from Google Authenticator after your password.')
                        : __('You sign in with your password only. Turn this on to also ask for a code from Google Authenticator.') }}
                </p>
                @if ($locked)
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Required for admin staff, so it can\'t be turned off. A super admin can change that below.') }}</p>
                @endif
            </div>
        </div>

        @if ($state['hasPassword'])
            <button
                type="button"
                role="switch"
                aria-checked="{{ $on ? 'true' : 'false' }}"
                aria-label="{{ __('Two-step sign-in') }}"
                wire:click="toggleTwoFactor"
                wire:loading.attr="disabled"
                @disabled($locked)
                class="flex shrink-0 items-center gap-2 self-start disabled:cursor-not-allowed disabled:opacity-60 sm:self-center"
            >
                <span @class([
                    'relative inline-flex h-6 w-11 items-center rounded-full transition-colors',
                    'bg-primary-600' => $on,
                    'bg-gray-300 dark:bg-gray-600' => ! $on,
                ])>
                    <span @class([
                        'inline-block size-5 rounded-full bg-white shadow transition-transform',
                        'translate-x-5.5' => $on,
                        'translate-x-0.5' => ! $on,
                    ])></span>
                </span>
                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $state['enabled'] ? __('On') : __('Off') }}</span>
            </button>
        @endif
    </div>

    @unless ($state['hasPassword'])
        <p class="text-sm text-gray-500 dark:text-gray-400">
            {{ __('You sign in with an SMS code. Add a password to sign in without one and to turn on two-factor authentication.') }}
            <a href="{{ route('settings.security') }}" class="font-semibold text-primary-600 hover:underline dark:text-primary-400">{{ __('Account security') }}</a>
        </p>
    @endunless

    @if ($mode === 'password')
        <form wire:submit="confirmTwoFactorPassword" class="fi-tfa-panel space-y-3">
            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Confirm your password') }}</p>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('For your security, enter your password before changing two-step sign-in.') }}</p>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
                <div class="w-full sm:max-w-xs">
                    <input type="password" wire:model="tfaPassword" autocomplete="current-password" aria-label="{{ __('Password') }}" placeholder="{{ __('Password') }}" class="fi-tfa-input w-full" autofocus />
                    @if ($errors->has('tfaPassword'))
                        <p class="mt-1 text-sm text-danger-600 dark:text-danger-400">{{ $errors->first('tfaPassword') }}</p>
                    @endif
                </div>
                <div class="flex gap-2">
                    <x-filament::button type="submit" wire:target="confirmTwoFactorPassword">{{ __('Continue') }}</x-filament::button>
                    <x-filament::button color="gray" type="button" wire:click="resetTwoFactorForm">{{ __('Cancel') }}</x-filament::button>
                </div>
            </div>
        </form>
    @endif

    @if ($mode === 'setup' && $state['qrSvg'])
        <div class="fi-tfa-panel space-y-4">
            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Set up the app') }}</p>
            <div class="flex flex-col gap-5 md:flex-row">
                <div class="self-start rounded-lg border border-gray-200 bg-white p-2 [&_svg]:size-36 dark:border-gray-700" role="img" aria-label="{{ __('QR code for your authenticator app') }}">
                    {!! $state['qrSvg'] !!}
                </div>
                <ol class="list-decimal space-y-2 ps-4 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                    <li>{{ __('Open Google Authenticator and tap “+”.') }}</li>
                    <li>{{ __('Scan the QR code, or enter this key by hand:') }}</li>
                    <li class="-ms-4 list-none">
                        <div class="flex flex-wrap items-center gap-2">
                            <code class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 font-mono text-[0.8rem] tracking-wider text-gray-950 dark:border-gray-700 dark:bg-gray-950 dark:text-white">{{ $state['secret'] }}</code>
                            <button type="button" wire:click="newTwoFactorKey" class="inline-flex items-center gap-1.5 text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400">
                                {{ \Filament\Support\generate_icon_html(\Filament\Support\Icons\Heroicon::OutlinedKey, size: \Filament\Support\Enums\IconSize::Small) }}
                                {{ __('New key') }}
                            </button>
                        </div>
                    </li>
                    <li>{{ __('Type the 6-digit code the app shows to confirm.') }}</li>
                </ol>
            </div>
            <form wire:submit="confirmTwoFactor" class="flex flex-col gap-3 sm:flex-row sm:items-start">
                <div>
                    <input
                        wire:model="tfaCode"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="6"
                        aria-label="{{ __('6-digit code') }}"
                        placeholder="123456"
                        x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 6)"
                        class="fi-tfa-input w-full text-center tracking-[0.3em] sm:w-40"
                    />
                    @if ($errors->has('tfaCode'))
                        <p class="mt-1 text-sm text-danger-600 dark:text-danger-400">{{ $errors->first('tfaCode') }}</p>
                    @endif
                </div>
                <div class="flex gap-2">
                    <x-filament::button type="submit" wire:target="confirmTwoFactor">{{ __('Turn on') }}</x-filament::button>
                    <x-filament::button color="gray" type="button" wire:click="cancelTwoFactorSetup">{{ __('Cancel') }}</x-filament::button>
                </div>
            </form>
        </div>
    @endif

    @if ($mode === 'confirm-off')
        <div class="flex flex-col justify-between gap-3 rounded-lg border border-warning-300 bg-warning-50 p-4 sm:flex-row sm:items-center dark:border-warning-500/30 dark:bg-warning-500/10">
            <p class="text-sm leading-relaxed text-warning-800 dark:text-warning-300">{{ __('Turn off Google Authenticator? You will sign in with your password only.') }}</p>
            <div class="flex shrink-0 gap-2">
                <x-filament::button color="gray" type="button" wire:click="resetTwoFactorForm">{{ __('Keep on') }}</x-filament::button>
                <x-filament::button color="warning" type="button" wire:click="turnOffTwoFactor">{{ __('Turn off') }}</x-filament::button>
            </div>
        </div>
    @endif

    @if ($mode === 'codes')
        <div class="fi-tfa-panel space-y-3">
            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Recovery codes') }}</p>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Store these somewhere safe. Each code signs you in once if you lose your phone.') }}</p>
            <div class="grid max-w-md grid-cols-2 gap-2 rounded-lg border border-gray-200 bg-white p-3 font-mono text-sm text-gray-950 dark:border-gray-700 dark:bg-gray-950 dark:text-white">
                @foreach ($state['recoveryCodes'] as $recoveryCode)
                    <span>{{ $recoveryCode }}</span>
                @endforeach
            </div>
            <x-filament::button type="button" wire:click="resetTwoFactorForm">{{ __('I\'ve saved them') }}</x-filament::button>
        </div>
    @endif
</div>
