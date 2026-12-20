<?php

namespace App\Http\Controllers;

use App\Models\Page;
use Illuminate\Contracts\View\View;

/** The pages of the site map, built from blocks in the admin (Admin › Pages). */
class PageController extends Controller
{
    public function home(): View
    {
        return $this->render('home');
    }

    public function show(string $page): View
    {
        abort_unless(array_key_exists($page, Page::ROUTES), 404);

        return $this->render($page);
    }

    private function render(string $slug): View
    {
        $page = Page::query()->where('slug', $slug)->with(['blocks', 'media'])->first();

        // A draft is visible to staff who edit pages, with a banner; visitors get 404.
        abort_if($page === null || (! $page->is_published && ! request()->user()?->can('pages.manage')), 404);

        return view('pages.page', ['page' => $page, 'preview' => ! $page->is_published]);
    }
}
