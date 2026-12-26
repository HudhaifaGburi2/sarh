<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** /quote: the request form in a page, for links opened in a new tab or shared. */
class QuoteController extends Controller
{
    public function __invoke(Request $request): View
    {
        $id = fn (string $key): ?int => ctype_digit((string) $request->query($key)) ? (int) $request->query($key) : null;

        return view('pages.quote', ['product' => $id('product'), 'photo' => $id('photo'), 'category' => $id('category'),
            'choice' => $request->string('choice')->limit(60, '')->value(), 'packing' => $request->string('packing')->limit(60, '')->value()]);
    }
}
