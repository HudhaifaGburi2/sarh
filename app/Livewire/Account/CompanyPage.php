<?php

namespace App\Livewire\Account;

use App\Enums\OrganizationType;
use App\Enums\Source;
use App\Http\Controllers\AccountController;
use App\Models\Organization;
use App\Models\User;
use App\Partners\Partners;
use App\PhoneLogin\PhoneLogin;
use App\Support\Origin;
use App\Support\Refused;
use Closure;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A page of a company's account. A press of a button does not pass the page's route again, so
 * who may do it is asked on every request, not only when the page opens.
 */
abstract class CompanyPage extends Component
{
    protected const TYPE = OrganizationType::Merchant;

    #[Locked]
    public Organization $company;

    public function mount(Organization $company): void
    {
        $this->company = $company;
        $this->guard();
    }

    public function hydrate(): void
    {
        $this->guard();
    }

    protected function user(): User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : abort(403);
    }

    /** $key: the button's own id, so that a second press of it does nothing new. */
    protected function by(?string $key = null): Origin
    {
        return new Origin($this->user(), Source::Company, $key);
    }

    /** Runs an action and says how it went. */
    protected function attempt(Closure $do, string $done): bool
    {
        try {
            $do();
        } catch (Refused $refused) {
            $this->say($refused->forCompany(), 'warning');

            return false;
        }

        $this->say($done);

        return true;
    }

    protected function say(string $message, string $type = 'success'): void
    {
        $this->dispatch('toast', message: $message, type: $type);
    }

    private function guard(): void
    {
        abort_unless(AccountController::isOpen(), 404);
        // "This page has expired": loading it again leads to the sign-in.
        abort_if(PhoneLogin::isOver($this->user()), 419);
        $company = Partners::find($this->user(), $this->company->id);
        abort_unless($company?->type === static::TYPE, 403);
    }
}
