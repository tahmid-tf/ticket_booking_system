{{--
    One event's payout or cancellation for an admin to review: the amount and where it goes,
    the calculation line by line, checks, and past requests and payments.
    Data comes from App\Filament\Resources\Payouts\Pages\ViewPayout.
--}}
@php
    use App\Enums\EventPayoutState;
    use App\Enums\PayoutStatus;
    use App\Support\Money;
    use Filament\Support\Enums\IconSize;
    use Filament\Support\Icons\Heroicon;

    $zone = config('brand.display_timezone');
    $money = fn (int $paisa) => ($paisa < 0 ? '−' : '').Money::format(abs($paisa), app()->getLocale(), decimals: true);
    $at = fn ($date) => $date?->timezone($zone)->translatedFormat('j M Y, g:i a');
    $icon = fn (Heroicon $icon) => \Filament\Support\generate_icon_html($icon, size: IconSize::Small);
    $problems = collect($checks)->where('ok', false)->count();
    $accountLabels = [
        'bank_name' => __('Bank'),
        'branch' => __('Branch'),
        'account_number' => __('Account number'),
        'routing_number' => __('Routing number'),
        'wallet_number' => __('Wallet number'),
    ];
    $card = 'rounded-xl border border-gray-200 bg-white p-5 dark:border-white/10 dark:bg-gray-900';
    $heading = 'text-base font-semibold text-gray-950 dark:text-white';
    $muted = 'text-gray-500 dark:text-gray-400';
@endphp

<div class="grid grid-cols-1 items-start gap-6 text-sm text-gray-950 lg:grid-cols-3 dark:text-white">
    <div class="grid min-w-0 grid-cols-1 gap-6 lg:col-span-2">
        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-gray-200 pb-4 dark:border-white/10">
                <div>
                    {{-- The page header already names the event on larger screens. --}}
                    <p class="text-base font-semibold lg:hidden">{{ $event->title }}</p>
                    <p class="lg:text-base lg:font-semibold">{{ $event->organization?->name }}</p>
                </div>
                <x-filament::badge :color="$state->getColor()">{{ $state->getLabel() }}</x-filament::badge>
            </div>
            <div class="mt-4">
                <p class="{{ $muted }}">{{ $request || $showCalculation ? __('To pay the organizer') : __('Paid to the organizer') }}</p>
                <p class="mt-1 text-3xl font-bold tabular-nums">{{ $money($request || $showCalculation ? $breakdown->due() : (int) $history->whereNotNull('paid_at')->sum('amount')) }}</p>
            </div>
            @if ($request)
                <p class="mt-3 {{ $muted }}">
                    {{ __($isCancellation ? 'Cancellation requested by :name on :date' : 'Requested by :name on :date', ['name' => $request->requester?->name ?? __('a removed team member'), 'date' => $at($request->created_at)]) }}
                    @if ($request->amount !== $breakdown->due())
                        · {{ __('the amount was :amount then', ['amount' => $money($request->amount)]) }}
                    @endif
                </p>
                @if (filled($request->request_note))
                    <p class="mt-3 rounded-lg bg-gray-50 p-3 whitespace-pre-line dark:bg-white/5">@if ($isCancellation)<span class="{{ $muted }}">{{ __('Reason') }}:</span> @endif{{ $request->request_note }}</p>
                @endif
                @if ($isCancellation)
                    <div class="mt-3 rounded-lg border border-warning-300 bg-warning-50 p-3 dark:border-warning-500/40 dark:bg-warning-500/10">
                        <p class="font-semibold">{{ __('The organizer wants to cancel this event.') }}</p>
                        <p class="mt-1">{{ __('Ticket sales have stopped until you answer. If you confirm, the event is cancelled for good. If you reject, it goes back on sale.') }}</p>
                    </div>
                @endif
            @elseif ($showCalculation)
                <p class="mt-3 {{ $muted }}">{{ $state === EventPayoutState::Rejected ? __('The last request was rejected, but this money still belongs to the organizer. Wait for a new request, or pay it yourself once the problem is solved.') : __('The organizer has not asked for this yet. You can pay it without a request.') }}</p>
            @endif
            @if ($owedToBuyers > 0)
                <p class="mt-3 {{ $muted }}">{{ __('The organizer refunds the buyers :amount in ticket prices. Our fees are not given back.', ['amount' => $money($owedToBuyers)]) }}</p>
            @endif
        </section>

        @if ($showCalculation)
            <section class="{{ $card }}">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="{{ $heading }}">{{ __('Calculation') }}</h2>
                    <x-filament::button tag="a" :href="route('admin.payouts.calculation', $event->ulid)" color="gray" size="sm" :icon="Heroicon::OutlinedArrowDownTray">{{ __('Download PDF') }}</x-filament::button>
                </div>

                @foreach ($sections as $section)
                    <h3 class="mt-6 font-semibold">{{ $section['title'] }}</h3>
                    @if ($section['note'])
                        <p class="text-xs {{ $muted }}">{{ $section['note'] }}</p>
                    @endif
                    <dl class="mt-1 divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($section['rows'] as $row)
                            <div @class(['flex items-start justify-between gap-4 py-2.5', 'font-semibold' => $row['kind'] === 'total', 'text-base' => $row['kind'] === 'total' && $loop->parent->last])>
                                <dt class="min-w-0">
                                    {{ $row['label'] }}
                                    @foreach ($row['formulas'] as $formula)
                                        <span class="mt-0.5 block text-sm font-normal tabular-nums {{ $muted }}">{{ $formula }}</span>
                                    @endforeach
                                    @if ($row['note'])
                                        <span class="mt-0.5 block text-xs font-normal {{ $muted }}">{{ $row['note'] }}</span>
                                    @endif
                                </dt>
                                <dd class="shrink-0 tabular-nums">{{ $money($row['amount']) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endforeach
            </section>
        @endif

        @if ($history->isNotEmpty())
            <section class="{{ $card }}">
                <h2 class="{{ $heading }}">{{ __('History') }}</h2>
                <ol class="mt-2 divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($history as $payout)
                        <li class="py-4 last:pb-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-semibold tabular-nums">{{ $money($payout->amount) }}</p>
                                <x-filament::badge :color="$payout->status->getColor()">{{ $payout->status->getLabel() }}</x-filament::badge>
                            </div>
                            <p class="mt-1 {{ $muted }}">
                                {{ $payout->requested_by ? __($payout->is_cancellation ? 'Cancellation requested by :name on :date' : 'Requested by :name on :date', ['name' => $payout->requester?->name ?? __('a removed team member'), 'date' => $at($payout->created_at)]) : __('Paid without a request') }}
                            </p>
                            @if ($payout->status === PayoutStatus::Paid)
                                <p class="{{ $muted }}">{{ __($payout->is_cancellation ? 'Cancellation confirmed by :name on :date' : 'Paid by :name on :date', ['name' => $payout->processor?->name ?? '—', 'date' => $at($payout->paid_at)]) }}@if ($payout->amount > 0 && $payout->account) · {{ $payout->account->display_hint }}@endif</p>
                                @if (filled($payout->reference))
                                    <p class="{{ $muted }}">{{ __('Reference') }}: <span class="font-mono text-gray-950 dark:text-white">{{ $payout->reference }}</span></p>
                                @endif
                            @elseif ($payout->status === PayoutStatus::Rejected)
                                <p class="{{ $muted }}">{{ __('Rejected by :name on :date', ['name' => $payout->processor?->name ?? '—', 'date' => $at($payout->rejected_at)]) }}</p>
                            @endif
                            @if (filled($payout->request_note))
                                <p class="mt-2 whitespace-pre-line"><span class="{{ $muted }}">{{ $payout->is_cancellation ? __('Reason') : __('Organizer\'s note') }}:</span> {{ $payout->request_note }}</p>
                            @endif
                            @if (filled($payout->remarks))
                                <p class="mt-2 whitespace-pre-line"><span class="{{ $muted }}">{{ __('Remarks') }}:</span> {{ $payout->remarks }}</p>
                            @endif
                            @if ($payout->status === PayoutStatus::Paid)
                                <div class="mt-2 flex flex-wrap gap-4 font-medium text-primary-600 dark:text-primary-400">
                                    @if ($payout->proof())
                                        <a href="{{ route('admin.payouts.proof', $payout->ulid) }}" target="_blank" rel="noreferrer" class="inline-flex items-center gap-1.5 hover:underline">{{ $icon(Heroicon::OutlinedPaperClip) }} {{ __('Transaction copy') }}</a>
                                    @endif
                                    @if ($payout->settlement_id)
                                        <a href="{{ route('admin.payouts.statement', $payout->ulid) }}" class="inline-flex items-center gap-1.5 hover:underline">{{ $icon(Heroicon::OutlinedArrowDownTray) }} {{ __('Statement (PDF)') }}</a>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </div>

    <div class="grid min-w-0 grid-cols-1 gap-6">
        @if ($checks !== [])
            <section class="{{ $card }}">
                <h2 class="{{ $heading }}">{{ __('Checks') }}</h2>
                <p class="mt-1 {{ $muted }}">{{ $problems === 0 ? __('Everything matches.') : trans_choice('{1} 1 thing needs your attention.|[2,*] :count things need your attention.', $problems, ['count' => $problems]) }}</p>
                <ul class="mt-4 grid gap-3">
                    @foreach ($checks as $check)
                        <li class="flex items-start gap-2.5">
                            <span @class(['mt-0.5 shrink-0', 'text-success-600 dark:text-success-400' => $check['ok'], 'text-danger-600 dark:text-danger-400' => ! $check['ok']])>{{ $icon($check['ok'] ? Heroicon::CheckCircle : Heroicon::ExclamationTriangle) }}</span>
                            <span>
                                <span class="sr-only">{{ $check['ok'] ? __('OK') : __('Needs attention') }}:</span>
                                {{ $check['label'] }}
                                @if ($check['detail'])
                                    <span class="block {{ $muted }}">{{ $check['detail'] }}</span>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="{{ $card }}">
            <h2 class="{{ $heading }}">{{ __('Payout account') }}</h2>
            @if ($account)
                <dl class="mt-3 grid gap-2.5">
                    <div><dt class="{{ $muted }}">{{ __('Account name') }}</dt><dd class="font-medium">{{ $account->account_name }}</dd></div>
                    @if ($showAccount)
                        @foreach ($account->details ?? [] as $key => $value)
                            <div><dt class="{{ $muted }}">{{ $accountLabels[$key] ?? $key }}</dt><dd class="font-mono select-all">{{ $value }}</dd></div>
                        @endforeach
                    @else
                        <div><dt class="{{ $muted }}">{{ __('Account') }}</dt><dd class="font-medium">{{ $account->display_hint }}</dd></div>
                    @endif
                </dl>
                @unless ($showAccount)
                    <x-filament::button color="gray" size="sm" class="mt-4" wire:click="revealAccount">{{ __('Show full number') }}</x-filament::button>
                    <p class="mt-2 text-xs {{ $muted }}">{{ __('Viewing it is recorded.') }}</p>
                @endunless
            @else
                <p class="mt-2 {{ $muted }}">{{ __('The organizer has not added one yet.') }}</p>
            @endif
        </section>

        <section class="{{ $card }}">
            <h2 class="{{ $heading }}">{{ __('Event') }}</h2>
            <dl class="mt-3 grid gap-2.5">
                <div>
                    <dt class="{{ $muted }}">{{ __('Organizer') }}</dt>
                    <dd class="font-medium">
                        @if ($organizationUrl)
                            <a href="{{ $organizationUrl }}" class="text-primary-600 hover:underline dark:text-primary-400">{{ $event->organization->name }}</a>
                        @else
                            {{ $event->organization?->name }}
                        @endif
                    </dd>
                </div>
                <div><dt class="{{ $muted }}">{{ $event->starts_at?->isFuture() ? __('Starts') : __('Started') }}</dt><dd>{{ $at($event->starts_at) }}</dd></div>
                @if ($event->ends_at)
                    <div><dt class="{{ $muted }}">{{ $event->ends_at->isFuture() ? __('Ends') : __('Ended') }}</dt><dd>{{ $at($event->ends_at) }}</dd></div>
                @endif
            </dl>
        </section>
    </div>
</div>
