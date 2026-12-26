<?php

namespace App\Http\Controllers;

use App\Sso\Provider;
use App\Sso\SsoLogin;
use App\Support\Locales;
use Illuminate\Http\RedirectResponse as Redirect;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;

/**
 * To Google and back (ADR 0031). The address they come back to is registered there, so it has no language in it: that is
 * kept in the session, with the kind of account they are registering.
 */
class SsoController extends Controller
{
    private const SESSION_KEY = 'account.sso';

    public function start(Request $request, Provider $provider): RedirectResponse
    {
        abort_unless(AccountController::isOpen() && $provider->isReady(), 404);
        $request->session()->put(self::SESSION_KEY, ['locale' => app()->getLocale(), 'as' => $request->query('as')]);

        // Phones and office computers are shared: ask which account.
        $driver = Socialite::driver($provider->value);

        return ($driver instanceof AbstractProvider ? $driver->with(['prompt' => 'select_account']) : $driver)->redirect();
    }

    public function callback(Request $request, Provider $provider, SsoLogin $signIn): Redirect
    {
        abort_unless(AccountController::isOpen() && $provider->isReady(), 404);
        $kept = (array) $request->session()->pull(self::SESSION_KEY, []);
        $locale = in_array($kept['locale'] ?? null, LaravelLocalization::getSupportedLanguagesKeys(), true) ? $kept['locale'] : Locales::SOURCE;
        app()->setLocale($locale);

        try {
            $theirs = Socialite::driver($provider->value)->user();
        } catch (Throwable $e) {
            // Closing Google's page is no error of ours.
            $request->has('error') || report($e);

            return redirect("/{$locale}/account")->with('account.error', __('account.errors.sso'));
        }

        if (! $signIn($provider, $theirs)) {
            return redirect("/{$locale}/account")->with('account.error', __('account.errors.not_allowed'));
        }

        $request->session()->put(AccountController::AS_KEY, $kept['as'] ?? null);

        return redirect("/{$locale}/account");
    }
}
