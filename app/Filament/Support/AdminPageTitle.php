<?php

namespace App\Filament\Support;

use Filament\Pages\Page;
use Filament\Resources\Pages\Page as ResourcePage;

/**
 * The section name shown in the admin header before the browser fills in the
 * page's own heading, e.g. "Organizations" for the organizations list.
 */
final class AdminPageTitle
{
    public static function forCurrentRoute(): string
    {
        $page = request()->route()?->getAction('controller');
        $page = is_string($page) ? strtok($page, '@') : null;

        return match (true) {
            $page !== null && is_subclass_of($page, ResourcePage::class) => $page::getResource()::getNavigationLabel(),
            $page !== null && is_subclass_of($page, Page::class) => $page::getNavigationLabel(),
            default => __('Dashboard'),
        };
    }
}
