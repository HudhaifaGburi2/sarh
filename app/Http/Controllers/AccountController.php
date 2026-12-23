<?php

namespace App\Http\Controllers;

use App\PhoneLogin\PhoneLogin;
use Illuminate\Contracts\View\View;

class AccountController extends Controller
{
    public function __invoke(): View
    {
        abort_unless(self::isOpen(), 404);

        return view('pages.account');
    }

    /** Shown in the menu and after a request only when a merchant can really sign in. */
    public static function isOpen(): bool
    {
        return config('sarh.features.client_portal') && app(PhoneLogin::class)->isOpen();
    }
}
