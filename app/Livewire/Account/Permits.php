<?php

namespace App\Livewire\Account;

use App\Certificates\Yard;
use App\Drivers\DriverSheet;
use App\Enums\OrganizationType;
use App\Enums\PermitStatus;
use App\Models\PermitList;
use App\Models\PermitName;
use App\Permits\RunPermit;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * البرقيات a manufacturer has from us: the drivers of a trader for one axis. It downloads their file, submits them for
 * the security permit, and says when the permit is given and who did not get it (ADR 0030).
 */
class Permits extends CompanyPage
{
    protected const TYPE = OrganizationType::Manufacturer;

    /** The list whose names are shown. */
    public ?int $open = null;

    public function toggle(int $list): void
    {
        $this->open = $this->open === $list ? null : $list;
    }

    public function download(int $list): ?StreamedResponse
    {
        $list = $this->find($list);

        return $list ? DriverSheet::permit($list, $this->user()) : null;
    }

    public function approve(int $list, RunPermit $run): void
    {
        if ($list = $this->find($list, PermitStatus::Sent)) {
            $this->attempt(fn () => $run->approve($list), __('permits.page.approved_done', ['day' => RunPermit::usualEnd()]));
        }
    }

    /** They got the permit or not. Also after it was given: a name can be taken off later. */
    public function mark(int $name, bool $refused, RunPermit $run): void
    {
        $name = PermitName::query()->with('list')->find($name);

        if ($name && $this->find($name->permit_list_id)) {
            $run->refuseName($name, $refused);
            $this->say(__('permits.page.saved'));
        }
    }

    public function render(): View
    {
        $lists = Yard::permits($this->company);

        return view('livewire.account.permits', [
            'lists' => $lists,
            'names' => $lists->contains('id', $this->open) ? PermitName::query()->where('permit_list_id', $this->open)->orderBy('id')->get(['id', 'permit_list_id', 'full_name', 'plate', 'refused_at']) : null,
        ]);
    }

    /** One of its own that we have sent, asked again: the number comes from the browser. */
    private function find(int $id, ?PermitStatus $status = null): ?PermitList
    {
        $list = Yard::permits($this->company)->find($id);

        if ($list === null || ($status && $list->status !== $status)) {
            $this->say(__('permits.page.gone'), 'info');

            return null;
        }

        return $list;
    }
}
