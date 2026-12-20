<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class PageController extends Controller
{
    /** Pages that exist in the site map; content arrives in later delivery steps. */
    public const PLACEHOLDERS = ['products', 'quote', 'about', 'quality', 'logistics', 'markets', 'contact', 'privacy', 'terms'];

    public function home(): View
    {
        return view('pages.home');
    }

    public function show(string $page): View
    {
        abort_unless(in_array($page, self::PLACEHOLDERS, true), 404);

        return view('pages.placeholder', ['page' => $page]);
    }
}
