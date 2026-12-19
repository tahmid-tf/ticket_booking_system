{{-- What an admin is about to do with money. Filled by App\Filament\Support\ConfirmStep. --}}
<div class="grid gap-4 text-sm text-gray-950 dark:text-white">
    <dl class="divide-y divide-gray-100 rounded-lg border border-gray-200 px-4 dark:divide-white/5 dark:border-white/10">
        @foreach ($summary as $label => $value)
            <div class="flex items-start justify-between gap-6 py-2.5">
                <dt class="shrink-0 text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                <dd class="min-w-0 text-right font-semibold break-words whitespace-pre-line">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
    <p class="text-gray-600 dark:text-gray-300">{{ $warning }}</p>
</div>
