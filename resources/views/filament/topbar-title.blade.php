{{--
    The page title in the header, like the organizer panel's header. The
    server gives the section name; once the page is in the browser the exact
    page heading (e.g. "View Test Organization") replaces it. wire:ignore keeps
    it when the header redraws itself.
--}}
<h1
    wire:ignore
    x-data
    x-init="$el.textContent = document.querySelector('.fi-main .fi-header-heading')?.textContent.trim() || $el.textContent"
    class="fi-admin-topbar-title"
>{{ \App\Filament\Support\AdminPageTitle::forCurrentRoute() }}</h1>
