<?php

namespace App\Livewire\Account\Concerns;

use App\Http\Controllers\AccountController;
use App\Models\User;
use App\PhoneLogin\PhoneLogin;
use App\Support\Digits;
use App\Support\Phone;
use Livewire\Attributes\Locked;

/** A phone and the code that shows it is theirs: we send it, or they take it from our chat. Its form is x-account.code-form. */
trait AsksForCode
{
    public string $phone = '';

    public string $code = '';

    #[Locked]
    public ?string $sentTo = null;

    /** We sent the code; otherwise they take it from the chat. */
    #[Locked]
    public bool $wasSent = true;

    public function changePhone(): void
    {
        $this->reset('sentTo', 'code');
        $this->resetValidation();
    }

    private function askForCode(PhoneLogin $login): void
    {
        $asked = $login->request($this->phone, request()->ip());
        $this->sentTo = $asked->phone;
        $this->wasSent = $asked->sent;
        $this->code = '';
        $this->dispatch('code-sent');
    }

    private function checkCode(PhoneLogin $login): User
    {
        abort_unless(AccountController::isOpen() && $this->sentTo !== null, 404);
        $this->resetValidation();

        return $login->verify($this->sentTo, (string) preg_replace('/\D+/', '', Digits::latin($this->code)));
    }

    /** @return array{chat: string|null, masked: string|null} */
    private function codeForm(PhoneLogin $login): array
    {
        return ['chat' => $login->chatLink(), 'masked' => $this->sentTo ? Phone::masked($this->sentTo) : null];
    }
}
