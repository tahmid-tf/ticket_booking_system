{{-- The signed-in admin, shown where the organizer panel shows its organization card. --}}
@php
    $admin = filament()->auth()->user();
    $role = $admin?->getRoleNames()->first();
@endphp
@if ($admin)
    <div class="fi-admin-identity">
        <span class="grid size-9 shrink-0 place-items-center rounded-lg text-sm font-bold" style="background-color: var(--org-accent); color: var(--org-accent-foreground)">
            {{ mb_strtoupper(mb_substr($admin->name, 0, 1)) }}
        </span>
        <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ config('brand.name') }} {{ __('Admin') }}</p>
            <p class="text-xs break-words text-gray-500 dark:text-gray-400">{{ $admin->name }}</p>
            @if ($role)
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __(str($role)->replace('_', ' ')->ucfirst()->toString()) }}</p>
            @endif
        </div>
    </div>
@endif
