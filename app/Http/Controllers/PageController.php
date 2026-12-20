<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Support\Seo\PageMeta;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Render a published content page in the visitor's language. Return a 404 for unpublished
 * pages, even when the visitor knows the URL.
 */
class PageController extends Controller
{
    public function show(Page $page): Response
    {
        abort_unless($page->is_published, 404);

        $title = $page->localizedTitle();
        $html = $page->html();

        return Inertia::render('pages/show', [
            'page' => [
                'title' => $title,
                'html' => $html,
                'updated_at' => $page->updated_at->toIso8601String(),
            ],
        ])->withViewData('meta', PageMeta::make($title.' · '.config('brand.name'), mb_strimwidth(trim(strip_tags($html)), 0, 160, '…')));
    }
}
