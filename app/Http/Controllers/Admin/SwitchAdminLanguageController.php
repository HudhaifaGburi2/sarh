<?php

namespace App\Http\Controllers\Admin;

use App\Http\Middleware\SetAdminLocale;
use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Switches the admin interface between Arabic and English. */
class SwitchAdminLanguageController
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(Locales::supports($locale), 404);

        $request->session()->put(SetAdminLocale::SESSION_KEY, $locale);

        return redirect()->back(fallback: filament()->getUrl());
    }
}
