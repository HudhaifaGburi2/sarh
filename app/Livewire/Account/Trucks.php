<?php

namespace App\Livewire\Account;

use App\Certificates\CertificateFacts;
use App\Certificates\Quantity;
use App\Certificates\RecordCertificate;
use App\Certificates\Sheet\ImportSheet;
use App\Certificates\Sheet\SheetForSite;
use App\Certificates\Sheet\SheetNotRead;
use App\Certificates\Yard;
use App\Enums\CertificateBasis;
use App\Enums\CertificateProblem;
use App\Enums\OrganizationType;
use App\Enums\Source;
use App\Models\LoadingCertificate;
use App\Models\SheetImport;
use App\Models\Shipment;
use App\Models\Site;
use App\Support\Digits;
use App\Support\Origin;
use App\Support\Refused;
use App\Support\TypedDate;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A manufacturer gives بوجر to the trucks that load at its sites: one by one here, or many in an Excel sheet. */
class Trucks extends CompanyPage
{
    use WithFileUploads;

    protected const TYPE = OrganizationType::Manufacturer;

    /** The truck whose certificate is being written. */
    #[Locked]
    public ?string $open = null;

    /** @var array{number: string, issued_on: string, weight: string, volume: string, seals: string, left_at: string} as typed */
    public array $form = self::EMPTY;

    private const EMPTY = ['number' => '', 'issued_on' => '', 'weight' => '', 'volume' => '', 'seals' => '', 'left_at' => ''];

    public ?int $site = null;

    /** @var UploadedFile|null */
    public $file;

    /** What became of the rows of the file just sent. */
    #[Locked]
    public ?int $sheet = null;

    public function write(string $tracking): void
    {
        $this->resetValidation();

        if ($this->open === $tracking) {
            $this->reset('open', 'form');

            return;
        }

        $trip = $this->truck($tracking);
        if ($trip === null) {
            return;
        }

        $written = $trip->certificate;
        $this->open = $tracking;
        $this->form = $written ? $this->typed($written) : [...self::EMPTY, 'issued_on' => now((string) config('sarh.display_timezone'))->toDateString()];
    }

    public function save(RecordCertificate $record): void
    {
        $trip = $this->truck((string) $this->open);
        if ($trip === null) {
            return;
        }

        $wrong = fn (string $text): string => __("partners.trucks.wrong.{$text}");
        $this->validate([
            'form.number' => ['required', 'string', 'max:60'],
            'form.issued_on' => ['required', 'string', fn (string $a, string $value, Closure $fail) => TypedDate::parse($value) ?: $fail($wrong('date'))],
            'form.weight' => ['required', 'string', 'max:20', fn (string $a, string $value, Closure $fail) => Quantity::kg($value) ?: $fail($wrong('weight'))],
            'form.volume' => ['nullable', 'string', 'max:20', fn (string $a, string $value, Closure $fail) => $value === '' || Quantity::litres($value) ?: $fail($wrong('volume'))],
            'form.seals' => ['nullable', 'string', 'max:300'],
            'form.left_at' => ['nullable', 'string', fn (string $a, string $value, Closure $fail) => $value === '' || preg_match('/^(?:(?:[01]?\d|2[0-3]):[0-5]\d|24:00)$/', Digits::latin($value)) ?: $fail($wrong('time'))],
        ], ['required' => __('partners.truck.required')]);

        // The driver, truck and product in their Excel file stay, and are still held against the trip.
        $before = $trip->certificate?->basis === CertificateBasis::Photo ? null : $trip->certificate;
        $facts = CertificateFacts::fromText($this->form['number'], $this->form['issued_on'], $before?->driver_name, $before?->plate, $before?->product, $before?->consignee,
            $this->form['volume'], $this->form['weight'], $this->form['seals'], $this->form['left_at'], array_filter($this->form));

        try {
            $certificate = $record($trip, $facts, CertificateBasis::Manufacturer, $this->by());
        } catch (Refused $refused) {
            $this->say($refused->forCompany(), 'warning');

            return;
        }

        // What cannot be right stays open to be put right; what may be right is looked at by our staff.
        if ($certificate->isBlocked()) {
            $certificate->problems->filter(fn (CertificateProblem $problem): bool => $problem->isBlocking())
                ->each(fn (CertificateProblem $problem) => $this->addError(self::field($problem), $problem->label()));

            return;
        }

        $this->reset('open', 'form');
        $this->say(__('partners.trucks.'.($certificate->isConfirmed() ? 'saved' : 'being_checked'), ['number' => (string) $certificate->certificate_no]), $certificate->isConfirmed() ? 'success' : 'info');
    }

    public function download(): ?StreamedResponse
    {
        try {
            return SheetForSite::download($this->site());
        } catch (SheetNotRead $e) {
            $this->say($e->getMessage(), 'warning');

            return null;
        }
    }

    public function send(ImportSheet $import): void
    {
        // The result of an earlier file under this one's error would look like its own.
        $this->reset('sheet');
        $this->validate(['file' => ['required', 'file', 'extensions:xlsx', 'max:5120']], [
            'required' => __('partners.trucks.wrong.no_file'), 'extensions' => __('partners.trucks.wrong.not_excel'), 'max' => __('partners.trucks.wrong.big'),
        ]);
        $path = (string) $this->file->store('sheets', SheetImport::DISK);

        try {
            $sheet = $import($this->site(), $path, $this->file->getClientOriginalName(), new Origin($this->user(), Source::Excel));
        } catch (SheetNotRead $e) {
            // Nothing came of it, so it is not kept.
            Storage::disk(SheetImport::DISK)->delete($path);
            $this->addError('file', $e->getMessage());

            return;
        } finally {
            $this->reset('file');
        }

        $this->sheet = $sheet->id;
    }

    public function render(): View
    {
        $sites = Yard::sites($this->company);
        $this->site ??= $sites->first()?->id;

        return view('livewire.account.trucks', [
            'sites' => $sites,
            'trucks' => Yard::trucks($this->company),
            'report' => $this->sheet ? Yard::sheets($this->company)->find($this->sheet) : null,
        ]);
    }

    /** @return array{number: string, issued_on: string, weight: string, volume: string, seals: string, left_at: string} */
    private function typed(LoadingCertificate $certificate): array
    {
        return [
            'number' => (string) $certificate->certificate_no, 'issued_on' => (string) $certificate->issued_on?->toDateString(),
            'weight' => (string) $certificate->net_kg, 'volume' => (string) $certificate->volume_l, 'seals' => implode(' ', $certificate->seals),
            'left_at' => (string) $certificate->left_at?->copy()->setTimezone((string) config('sarh.display_timezone'))->format('H:i'),
        ];
    }

    private static function field(CertificateProblem $problem): string
    {
        return match ($problem) {
            CertificateProblem::DateMissing, CertificateProblem::DateFuture => 'form.issued_on',
            CertificateProblem::WeightMissing => 'form.weight',
            CertificateProblem::SealsRepeated, CertificateProblem::SealUsed => 'form.seals',
            default => 'form.number',
        };
    }

    /** Null when a colleague, a sheet or our staff was faster: the page says so and shows the trucks that still wait. */
    private function truck(string $tracking): ?Shipment
    {
        if ($trip = Yard::trucks($this->company)->firstWhere('tracking_no', $tracking)) {
            return $trip;
        }

        abort_unless(Shipment::query()->where('tracking_no', $tracking)->whereIn('loading_site_id', Yard::sites($this->company)->modelKeys())->exists(), 404);
        $this->reset('open', 'form');
        $this->say(__('partners.trucks.not_waiting'), 'info');

        return null;
    }

    private function site(): Site
    {
        return Yard::sites($this->company)->find($this->site) ?? abort(404);
    }
}
