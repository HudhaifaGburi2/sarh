<?php

namespace App\Http\Controllers;

use App\Support\BrandTokens;
use Illuminate\Http\Response;

/**
 * /{locale}/_components: every component in every state, in the current locale,
 * light and dark. Staff only and never indexed.
 */
class ComponentLibraryController extends Controller
{
    public function __invoke(): Response
    {
        $tokens = BrandTokens::all();

        $palette = collect($tokens)
            ->filter(fn (string $value) => str_starts_with($value, '#'))
            ->keys()
            ->groupBy(fn (string $name) => explode('-', $name)[0])
            ->all();

        $semantic = collect($tokens)
            ->filter(fn (string $value, string $name) => str_starts_with($value, 'var(') && ! str_starts_with($name, 'font'))
            ->keys()
            ->all();

        preg_match_all('/id="i-([a-z0-9-]+)"/', (string) file_get_contents(resource_path('views/partials/icon-sprite.blade.php')), $m);
        $icons = $m[1];

        return response()
            ->view('pages.components', compact('palette', 'semantic', 'tokens', 'icons'))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
