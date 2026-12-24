<?php

namespace App\Livewire\Account;

use App\Enums\OrganizationType;
use App\Enums\PlaceStatus;
use App\Loads\AcceptLoad;
use App\Loads\CompanyBoard;
use App\Loads\JoinWaitingList;
use App\Loads\LeaveLoad;
use App\Models\Driver;
use App\Models\Load;
use App\Models\LoadPlace;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** A cargo company takes places on our loads, each for one of its own drivers with their truck. */
class Loads extends CompanyPage
{
    protected const TYPE = OrganizationType::Carrier;

    /** The load whose drivers are listed. */
    #[Locked]
    public ?int $open = null;

    public ?int $driver = null;

    public function choose(int $load): void
    {
        $this->open = $this->open === $load ? null : $load;
        $this->driver = null;
        $this->resetValidation();
    }

    public function take(AcceptLoad $accept): void
    {
        [$load, $driver] = $this->picked();

        if ($this->attempt(fn () => $accept($load, $driver, $this->by()), __('partners.loads.taken', ['name' => $driver->full_name]))) {
            $this->reset('open', 'driver');
        }
    }

    public function wait(JoinWaitingList $join): void
    {
        [$load, $driver] = $this->picked();
        $place = null;

        $this->attempt(function () use ($join, $load, $driver, &$place): void {
            $place = $join($load, $driver, $this->by());
        }, __('partners.loads.waits', ['name' => $driver->full_name]));

        if ($place) {
            $this->reset('open', 'driver');
        }
    }

    /** A place came free for a driver who was waiting. */
    public function accept(int $place, AcceptLoad $accept): void
    {
        if (! $place = $this->place($place)) {
            return;
        }

        $this->attempt(fn () => $accept($place->announcement, $place->driver, $this->by()), __('partners.loads.taken', ['name' => $place->driver->full_name]));
    }

    public function leave(int $place, LeaveLoad $leave): void
    {
        if (! $place = $this->place($place)) {
            return;
        }

        $this->attempt(fn () => $leave($place, $this->by(), __('loads.by_company', [], 'ar')), __('partners.loads.left', ['name' => $place->driver->full_name]));
    }

    public function render(LeaveLoad $leave): View
    {
        $loads = CompanyBoard::loads($this->company);
        $open = $loads->find($this->open);

        return view('livewire.account.loads', [
            'loads' => $loads,
            'choices' => $open ? CompanyBoard::choices($this->company, $open, $this->by()) : [],
            'isLate' => $leave->isLate(...),
            'hasDrivers' => $loads->isEmpty() || CompanyBoard::drivers($this->company)->isNotEmpty(),
        ]);
    }

    /**
     * Only what the page offers can be picked: this company's drivers and the loads it sees.
     *
     * @return array{0: Load, 1: Driver}
     */
    private function picked(): array
    {
        $this->resetValidation();
        $load = $this->open ? CompanyBoard::load($this->company, $this->open) : null;
        $driver = $this->driver ? $this->company->drivers()->find($this->driver) : null;

        if (! $load) {
            $this->reset('open', 'driver');
            throw ValidationException::withMessages(['load' => __('refusals.closed')]);
        }

        return [$load, $driver ?? throw ValidationException::withMessages(['driver' => __('partners.loads.pick')])];
    }

    /** Null when the offer ran out, or the driver or our staff was faster: the page says so and shows how it stands. */
    private function place(int $id): ?LoadPlace
    {
        $place = LoadPlace::query()->with(['driver', 'announcement'])->whereRelation('driver', 'organization_id', $this->company->id)->find($id) ?? abort(404);

        if (! in_array($place->status, PlaceStatus::live(), true)) {
            $this->say(__('partners.loads.gone', ['name' => $place->driver->full_name]), 'info');

            return null;
        }

        return $place;
    }
}
