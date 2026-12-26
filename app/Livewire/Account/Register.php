<?php

namespace App\Livewire\Account;

use App\Enums\Governorate;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Enums\Source;
use App\Enums\TruckBody;
use App\Http\Controllers\AccountController;
use App\Models\Organization;
use App\Models\User;
use App\Partners\AccountKind;
use App\Partners\RegisterCompany;
use App\Partners\Supplies;
use App\Support\Countries;
use App\Support\Digits;
use App\Support\MapLink;
use App\Support\Position;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * /account/register, once the phone is confirmed: what kind of account, then the short form of that kind (ADR 0031).
 * While staff check the company it says so, and lets the same person correct what they sent.
 *
 * @property-read Organization|null $company
 */
class Register extends Component
{
    public string $kind = '';

    public bool $editing = false;

    public string $name = '';

    public string $person = '';

    public string $country = '';

    /** @var list<string> categories of the catalogue */
    public array $supplies = [];

    public string $other = '';

    public string $governorate = '';

    public string $city = '';

    public ?float $latitude = null;

    public ?float $longitude = null;

    /** A link from Google Maps, for someone who is not at the factory now. */
    public string $mapLink = '';

    public string $trucksPerDay = '';

    /** @var list<string> */
    public array $bodies = [];

    public string $hours = '';

    public string $fleetSize = '';

    public string $licenceNo = '';

    public bool $consent = false;

    public function mount(string $as = ''): void
    {
        $this->kind = AccountKind::read($as)->value ?? '';
        $user = $this->user();
        $this->person = $user->name === $user->phone_e164 ? '' : $user->name;
        $this->country = $this->countryOf((string) $user->contactPhone());
    }

    public function updatedKind(): void
    {
        $this->resetValidation();
        $this->editing = false;
        unset($this->company);
    }

    #[Computed]
    public function company(): ?Organization
    {
        $type = AccountKind::read($this->kind)?->company();

        return $type ? RegisterCompany::of($this->user(), $type) : null;
    }

    /** From the button "I am at the factory". */
    public function locate(float $latitude, float $longitude): void
    {
        $this->pin(new Position($latitude, $longitude));
    }

    public function updatedMapLink(string $value): void
    {
        $this->resetValidation(['mapLink', 'latitude']);

        if (trim($value) === '') {
            return;
        }

        // A short link makes us ask Google where it leads.
        $place = RateLimiter::attempt('map-link:'.$this->user()->id, 20, fn (): ?Position => MapLink::read(mb_substr($value, 0, 2000)), 3600);

        if (! $place instanceof Position) {
            $this->addError('mapLink', __('register.errors.map_link'));

            return;
        }

        $this->pin($place);
    }

    public function forgetPlace(): void
    {
        $this->reset('latitude', 'longitude', 'mapLink');
        $this->resetValidation(['mapLink', 'latitude']);
    }

    /** What they sent, to correct it while staff have not decided. */
    public function edit(): void
    {
        $company = $this->company();

        if ($company?->status !== OrganizationStatus::Pending) {
            return;
        }

        $site = $company->sites()->oldest('id')->first();
        $this->fill([
            'name' => $company->name, 'person' => (string) $company->contact_name, 'country' => $company->country_iso3,
            'fleetSize' => (string) $company->fleet_size, 'licenceNo' => (string) $company->licence_no, 'consent' => true, 'editing' => true,
            ...$site ? [
                'supplies' => array_map(strval(...), Supplies::of($site)), 'other' => (string) $site->other_products,
                'governorate' => $site->governorate->value ?? '', 'city' => (string) $site->city,
                'latitude' => $site->latitude === null ? null : (float) $site->latitude, 'longitude' => $site->longitude === null ? null : (float) $site->longitude,
                'trucksPerDay' => (string) $site->trucks_per_day, 'bodies' => $site->truck_bodies ?? [], 'hours' => (string) $site->loading_hours,
            ] : [],
        ]);
    }

    public function submit(RegisterCompany $register): void
    {
        $type = AccountKind::read($this->kind)?->company();

        if ($type === null) {
            throw ValidationException::withMessages(['kind' => __('register.errors.kind')]);
        }

        $number = fn (string $value): ?string => trim($value) === '' ? null : Digits::number($value);

        $input = [
            'name' => trim($this->name), 'person' => trim($this->person), 'country' => $this->country,
            'supplies' => $this->supplies, 'other' => trim($this->other), 'governorate' => $this->governorate, 'city' => trim($this->city),
            'latitude' => $this->latitude, 'longitude' => $this->longitude, 'trucks_per_day' => $number($this->trucksPerDay),
            'bodies' => $this->bodies, 'hours' => trim($this->hours), 'fleet_size' => $number($this->fleetSize), 'licence_no' => trim($this->licenceNo),
        ];
        // Every mistake at once, by the names of the fields here.
        $wrong = collect(RegisterCompany::check($type, $input)->errors()->toArray())->mapWithKeys(fn (array $why, string $field): array => [match ($field) {
            'trucks_per_day' => 'trucksPerDay', 'fleet_size' => 'fleetSize', 'licence_no' => 'licenceNo', 'longitude' => 'latitude', default => explode('.', $field)[0],
        } => $why])->all();
        $this->consent || $wrong['consent'] = [__('register.errors.consent')];

        if ($wrong !== []) {
            throw ValidationException::withMessages($wrong);
        }

        $company = $register($this->user(), $type, $input, Source::Company);

        $this->editing = false;
        unset($this->company);

        // A merchant follows their requests from now on; the others wait for our approval.
        if ($type === OrganizationType::Merchant || $company->status === OrganizationStatus::Approved) {
            $this->redirectRoute('account');
        }
    }

    public function render(): View
    {
        return view('livewire.account.register', [
            'kinds' => AccountKind::options(),
            'chosen' => AccountKind::read($this->kind),
            'products' => $this->kind === AccountKind::Factory->value ? Supplies::options() : collect(),
            'governorates' => collect(Governorate::cases())->mapWithKeys(fn (Governorate $one): array => [$one->value => $one->getLabel()])->all(),
            'truckBodies' => collect(TruckBody::cases())->mapWithKeys(fn (TruckBody $body): array => [$body->value => $body->getLabel()])->all(),
            'countries' => Countries::all(),
        ]);
    }

    private function pin(Position $place): void
    {
        $this->resetValidation(['mapLink', 'latitude']);

        if (! RegisterCompany::isInIraq($place)) {
            $this->addError('latitude', __('register.errors.outside'));

            return;
        }

        [$this->latitude, $this->longitude] = [round($place->latitude, 6), round($place->longitude, 6)];
    }

    /** Asked on every request, as on the pages of a company. */
    private function user(): User
    {
        abort_unless(AccountController::isOpen(), 404);

        return AccountController::user() ?? abort(419);
    }

    private function countryOf(string $phone): string
    {
        try {
            return (string) Countries::fromAlpha2((new PhoneNumber($phone))->getCountry());
        } catch (Throwable) {
            return '';
        }
    }
}
