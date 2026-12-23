@use('App\Support\Weight')
<div class="flex flex-col gap-s-6" data-account-page="certificates">
    <h2 class="heading heading-sub text-h4">{{ __('partners.pages.certificates') }}</h2>
    @if ($certificates->isEmpty() && $sheets->isEmpty())
        <x-empty-state icon="file-text" :title="__('partners.certificates.none')" :text="__('partners.certificates.none_text')" />
    @endif
    @if ($certificates->isNotEmpty())
        <ul class="flex flex-col gap-s-3">
            @foreach ($certificates as $certificate)
                <li class="flex flex-wrap items-start justify-between gap-s-3 rounded-md border border-border bg-surface p-s-5" data-certificate="{{ $certificate->certificate_no }}">
                    <dl class="grid flex-1 grid-cols-2 gap-s-4 md:grid-cols-4">
                        <x-account.fact :label="__('partners.trucks.number')"><bdi dir="ltr">{{ $certificate->certificate_no ?? '—' }}</bdi></x-account.fact>
                        <x-account.fact :label="__('partners.trucks.issued_on')"><bdi dir="ltr">{{ $certificate->issued_on?->format('Y-m-d') ?? '—' }}</bdi></x-account.fact>
                        <x-account.fact :label="__('partners.trucks.plate')"><bdi dir="ltr">{{ $certificate->shipment->plate }}</bdi></x-account.fact>
                        <x-account.fact :label="$certificate->shipment->product->localized('name')->text">{{ Weight::label($certificate->net_kg) ?: '—' }}</x-account.fact>
                    </dl>
                    <x-badge :variant="$certificate->isConfirmed() ? 'success' : 'warning'">{{ $certificate->status->getLabel() }}</x-badge>
                    @if (! $certificate->isConfirmed() && $certificate->problems->isNotEmpty())
                        <p class="w-full text-xs text-ink-muted">{{ $certificate->problems->map(fn ($problem) => $problem->label())->implode(' ') }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if ($sheets->isNotEmpty())
        <section class="flex flex-col gap-s-3">
            <h3 class="text-md font-semibold">{{ __('partners.certificates.files') }}</h3>
            @foreach ($sheets as $sheet)
                <details class="group rounded-md border border-border bg-surface px-s-5" data-file>
                    <summary class="flex min-h-14 cursor-pointer flex-wrap items-center justify-between gap-s-3 py-s-3">
                        <span class="flex flex-col gap-0.5"><bdi class="text-sm font-semibold">{{ $sheet->file_name }}</bdi><span class="text-xs text-ink-muted">{{ $sheet->created_at->timezone(config('sarh.display_timezone'))->format('Y-m-d H:i') }} · {{ $sheet->loadingSite->name }}</span></span>
                        <x-icon name="chevron-down" :size="18" class="transition-transform group-open:rotate-180" />
                    </summary>
                    <x-account.sheet-report :sheet="$sheet" />
                </details>
            @endforeach
        </section>
    @endif
</div>
