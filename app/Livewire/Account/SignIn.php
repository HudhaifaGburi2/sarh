<?php

namespace App\Livewire\Account;

use App\Http\Controllers\AccountController;
use App\Livewire\Account\Concerns\AsksForCode;
use App\Partners\AccountKind;
use App\PhoneLogin\PhoneLogin;
use App\Sso\Provider;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Two ways in (ADR 0031): Google, or a phone number and the code we send to it. On /account that is all; on
 * /account/register the kind of the new account is chosen first.
 */
class SignIn extends Component
{
    use AsksForCode;

    /** Set by the quote form after a request, so the phone need not be typed again. */
    public const PHONE_KEY = 'account.phone';

    #[Locked]
    public bool $register = false;

    /** Only when registering: which form comes after signing in. */
    public string $kind = '';

    public function mount(bool $register = false, string $as = ''): void
    {
        $this->register = $register;
        $this->kind = $as;
        $this->phone = (string) session(self::PHONE_KEY, '');
    }

    public function updatedKind(): void
    {
        $this->resetValidation('kind');
    }

    public function signInWith(string $provider): void
    {
        $provider = Provider::tryFrom($provider);
        abort_unless(AccountController::isOpen() && $provider?->isReady(), 404);

        if ($this->hasKind()) {
            $this->redirectRoute('account.sso', ['provider' => $provider->value, ...$this->register ? ['as' => $this->kind] : []]);
        }
    }

    public function sendCode(PhoneLogin $login): void
    {
        abort_unless(AccountController::isOpen(), 404);
        $this->resetValidation();
        $this->hasKind() && $this->askForCode($login);
    }

    public function verify(PhoneLogin $login): void
    {
        $this->checkCode($login);
        $this->register && session()->put(AccountController::AS_KEY, $this->kind);
        // A full load: the session and its CSRF token are new.
        $this->redirectRoute('account');
    }

    public function render(PhoneLogin $login): View
    {
        return view('livewire.account.sign-in', [
            ...$this->codeForm($login), 'chosen' => AccountKind::read($this->kind), 'kinds' => AccountKind::options(),
            'providers' => Provider::ready(), 'hasCode' => $login->isOpen(),
        ]);
    }

    private function hasKind(): bool
    {
        if (! $this->register || AccountKind::read($this->kind)?->company() !== null) {
            return true;
        }

        $this->addError('kind', __('register.errors.kind'));

        return false;
    }
}
