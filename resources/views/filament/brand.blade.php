{{-- The organizer panel's brand mark: a ticket in a rounded primary square, then the name. --}}
<span class="flex items-center gap-2 font-bold tracking-tight text-gray-950 dark:text-white">
    <span class="grid size-8 place-items-center rounded-lg bg-primary-600 text-white dark:bg-primary-500">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true">
            <path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z" />
            <path d="M13 5v2" />
            <path d="M13 17v2" />
            <path d="M13 11v2" />
        </svg>
    </span>
    {{ config('brand.name') }}
</span>
