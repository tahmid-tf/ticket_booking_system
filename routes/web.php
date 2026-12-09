<?php

use App\Http\Controllers\LocaleController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
| Phase 1: screens render with mock data from resources/js/data. Controllers
| and real props replace these closures from Phase 5 onwards.
*/

Route::inertia('/', 'home')->name('home');

Route::get('/events', fn (Request $request) => Inertia::render('events/index', [
    'filters' => $request->only('q', 'city', 'category', 'when', 'price'),
]))->name('events.index');

Route::get('/events/{slug}', fn (string $slug) => Inertia::render('events/show', [
    'slug' => $slug,
]))->name('events.show');

Route::get('/events/{slug}/seats', fn (Request $request, string $slug) => Inertia::render('events/seats', [
    'slug' => $slug,
    'tickets' => (array) $request->query('tickets', []),
]))->name('events.seats');

Route::get('/checkout/{slug}', fn (Request $request, string $slug) => Inertia::render('checkout/show', [
    'slug' => $slug,
    'tickets' => (array) $request->query('tickets', []),
    'seats' => $request->query('seats'),
]))->name('checkout.show');

Route::get('/checkout/{slug}/success', fn (string $slug) => Inertia::render('checkout/success', [
    'slug' => $slug,
]))->name('checkout.success');

Route::inertia('/tickets', 'tickets/index')->name('tickets.index');
Route::inertia('/pricing', 'pricing')->name('pricing');
Route::inertia('/organizer', 'organizer/dashboard')->name('organizer.dashboard');

if (! app()->isProduction()) {
    Route::inertia('/styleguide', 'styleguide')->name('styleguide');
}

Route::post('/locale/{locale}', [LocaleController::class, 'update'])->name('locale.update');
