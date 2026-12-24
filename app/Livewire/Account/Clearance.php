<?php

namespace App\Livewire\Account;

use App\Customs\AddPaper;
use App\Customs\BrokerDesk;
use App\Customs\Declaration;
use App\Customs\MoveClearance;
use App\Customs\Pack;
use App\Customs\RemovePaper;
use App\Enums\ClearanceStatus;
use App\Enums\CustomsPaperKind;
use App\Enums\OrganizationType;
use App\Enums\Source;
use App\Models\CustomsClearance;
use App\Models\Organization;
use App\Partners\PartnerPage;
use App\Support\Digits;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;

/** One truck's customs file: what to declare, its papers, and what customs said. */
class Clearance extends CompanyPage
{
    use WithFileUploads;

    protected const TYPE = OrganizationType::Broker;

    private const STEPS = ['submit' => ClearanceStatus::Submitted, 'ask' => ClearanceStatus::Query, 'clear' => ClearanceStatus::Cleared, 'reject' => ClearanceStatus::Rejected];

    #[Locked]
    public int $clearance = 0;

    /** The step whose fields are open. */
    #[Locked]
    public ?string $step = null;

    /** The id of this press of a button, so that a second one does nothing new. */
    #[Locked]
    public string $key = '';

    public string $declarationNo = '';

    public string $fee = '';

    public string $text = '';

    public string $kind = 'declaration';

    public string $number = '';

    /** @var UploadedFile|null */
    public $file;

    public function mount(Organization $company, int $clearance = 0): void
    {
        parent::mount($company);
        $this->clearance = $clearance;
    }

    /** Opens the fields of a step, or closes them. */
    public function choose(string $step): void
    {
        abort_unless(isset(self::STEPS[$step]), 404);
        $this->resetValidation();
        $this->step = $this->step === $step ? null : $step;
        $this->key = (string) Str::uuid();
        $this->declarationNo = (string) $this->file()->declaration_no;
        $this->reset('fee', 'text');
    }

    public function save(MoveClearance $move): void
    {
        $step = $this->step ?? abort(404);
        $this->fee = Digits::number($this->fee);
        $this->validate([
            'declarationNo' => [Rule::requiredIf(in_array($step, ['submit', 'clear'], true)), 'string', 'max:60'],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'text' => [Rule::requiredIf(in_array($step, ['ask', 'reject'], true)), 'string', 'max:400'],
        ], ['required' => __('partners.truck.required'), 'numeric' => __('customs.broker.fee_wrong'), 'min' => __('customs.broker.fee_wrong'), 'max' => __('customs.broker.long')]);

        $clearance = $this->file();
        $by = $this->by($this->key);
        $isDone = $this->attempt(fn () => match ($step) {
            'submit' => $move->submit($clearance, $by, $this->declarationNo),
            'ask' => $move->ask($clearance, $by, trim($this->text)),
            'reject' => $move->reject($clearance, $by, trim($this->text)),
            default => $move->clear($clearance, $by, $this->declarationNo, $this->fee === '' ? null : bcadd($this->fee, '0', 2)),
        }, __("customs.broker.done.{$step}"));

        if ($isDone) {
            $this->reset('step', 'text', 'fee');
        }
    }

    public function add(AddPaper $add): void
    {
        $this->validate([
            'kind' => ['required', Rule::enum(CustomsPaperKind::class)->only(CustomsPaperKind::uploaded())],
            'number' => ['nullable', 'string', 'max:80'],
            'file' => ['required', 'file', 'max:15360'],
        ], ['required' => __('customs.broker.no_file'), 'file' => __('customs.broker.no_file'), 'max' => __('driver.errors.file_size')]);

        $clearance = $this->file();
        abort_unless($clearance->status->isOpen() || $clearance->status === ClearanceStatus::Cleared, 404);
        $add($clearance, CustomsPaperKind::from($this->kind), $this->file, $this->by(), $this->number);
        $this->reset('file', 'number');
        $this->say(__('customs.broker.done.add'));
    }

    /** Only a paper this broker put in. */
    public function remove(int $paper, RemovePaper $remove): void
    {
        $remove($this->file(), $paper, $this->by());
        $this->say(__('customs.broker.done.remove'));
    }

    public function render(): View
    {
        $clearance = $this->file();

        return view('livewire.account.clearance', [
            'customs' => $clearance,
            'facts' => Declaration::of($clearance, app()->getLocale(), $clearance->status->isOpen()),
            'pack' => Pack::forBroker($clearance),
            // Taking back "cleared" is for our staff.
            'steps' => $clearance->status === ClearanceStatus::Cleared ? [] : array_keys(array_filter(self::STEPS, fn (ClearanceStatus $to): bool => in_array($to, $clearance->status->next(), true))),
            'kinds' => collect([CustomsPaperKind::Declaration, ...CustomsPaperKind::uploaded()])->unique()->mapWithKeys(fn (CustomsPaperKind $kind): array => [$kind->value => $kind->label()])->all(),
            'own' => Source::Company,
        ]);
    }

    private function file(): CustomsClearance
    {
        // Cancelled, or given to someone else, while the page was open: back to the list, which no longer has it.
        return BrokerDesk::find($this->company, $this->clearance) ?? abort(redirect()->route('account.page', [$this->company, PartnerPage::Clearances->value]));
    }
}
