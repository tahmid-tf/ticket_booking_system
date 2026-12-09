<?php

/*
| Routes exposed to the React frontend through @routes. Admin (Filament),
| Livewire and tooling routes are never called from React, and leaving them
| out keeps every page's HTML smaller.
*/

return [
    'except' => [
        'filament.*',
        'livewire.*',
        'default-livewire.*',
        'admin.*',
        'storage.*',
        'boost.*',
        'sitemap',
        'robots',
    ],
];
