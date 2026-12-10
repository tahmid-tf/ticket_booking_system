@php
    $account = $payout->account;
    $labels = [
        'bank_name' => __('Bank'),
        'branch' => __('Branch'),
        'account_number' => __('Account number'),
        'routing_number' => __('Routing number'),
        'wallet_number' => __('bKash number'),
    ];
@endphp
<dl class="grid grid-cols-3 gap-x-4 gap-y-2 text-sm">
    <dt class="text-gray-500">{{ __('Amount') }}</dt>
    <dd class="col-span-2 font-semibold">{{ \App\Support\Money::format($payout->amount) }}</dd>
    <dt class="text-gray-500">{{ __('Account name') }}</dt>
    <dd class="col-span-2">{{ $account->account_name }}</dd>
    <dt class="text-gray-500">{{ __('Method') }}</dt>
    <dd class="col-span-2">{{ $account->type->value }}</dd>
    @foreach ($account->details ?? [] as $key => $value)
        <dt class="text-gray-500">{{ $labels[$key] ?? $key }}</dt>
        <dd class="col-span-2 font-mono">{{ $value }}</dd>
    @endforeach
    <dt class="text-gray-500">{{ __('Verified') }}</dt>
    <dd class="col-span-2">{{ $account->verified_at?->timezone(config('brand.display_timezone'))->format('j M Y') ?? __('No') }}</dd>
</dl>
