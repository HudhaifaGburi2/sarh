<?php

namespace App\Livewire\Account;

use App\Http\Controllers\AccountController;
use App\PhoneLogin\PhoneLogin;
use App\Support\Digits;
use App\Support\Phone;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** /account before signing in: a phone number, then the code we send to it. */
class SignIn extends Component
{
    /** Set by the quote form after a request, so the phone need not be typed again. */
    public const PHONE_KEY = 'account.phone';

    public string $phone = '';

    public string $code = '';

    #[Locked]
    public ?string $sentTo = null;

    /** We sent the code; otherwise they take it from the chat. */
    #[Locked]
    public bool $wasSent = true;

    public function mount(): void
    {
        $this->phone = (string) session(self::PHONE_KEY, '');
    }

    public function sendCode(PhoneLogin $login): void
    {
        abort_unless(AccountController::isOpen(), 404);
        $this->resetValidation();
        $asked = $login->request($this->phone, request()->ip());
        $this->sentTo = $asked->phone;
        $this->wasSent = $asked->sent;
        $this->code = '';
        $this->dispatch('code-sent');
    }

    public function verify(PhoneLogin $login): void
    {
        abort_unless(AccountController::isOpen() && $this->sentTo !== null, 404);
        $this->resetValidation();
        $login->verify($this->sentTo, (string) preg_replace('/\D+/', '', Digits::latin($this->code)));
        // A full load: the session and its CSRF token are new.
        $this->redirectRoute('account');
    }

    public function changePhone(): void
    {
        $this->reset('sentTo', 'code');
        $this->resetValidation();
    }

    public function render(PhoneLogin $login): View
    {
        return view('livewire.account.sign-in', ['chat' => $login->chatLink(), 'masked' => $this->sentTo ? Phone::masked($this->sentTo) : null]);
    }
}
