{{--
    Admin: البوجر of a shipment. What it says, beside what was read from the driver's photo, and
    what does not fit. Inline styles only: the admin uses Filament's compiled CSS, not the site's.
--}}
@php
    use App\Certificates\CertificateFacts;
    use App\Enums\CertificateBasis;
    use App\Enums\ShipmentPaperKind;
    use App\Support\Weight;

    $certificate = $getRecord()->certificate;
    $paper = $getRecord()->paper(ShipmentPaperKind::Certificate);
    $facts = $certificate?->facts();
    $photo = $paper && $paper->values && $certificate?->basis !== CertificateBasis::Photo ? CertificateFacts::fromPhoto($paper, all: true) : null;
    $differs = $facts && $paper && $photo ? $facts->differences(CertificateFacts::fromPhoto($paper)) : [];
    $value = fn (?CertificateFacts $of, string $row): ?string => $of === null ? null : match ($row) {
        'certificate_no' => $of->number,
        'issued_on' => $of->issuedOn,
        'net_kg' => $of->netKg === null ? null : Weight::label($of->netKg),
        'volume_l' => $of->volumeL === null ? null : number_format($of->volumeL),
        'seals' => implode(' · ', $of->seals) ?: null,
        'left_at' => $of->leftAt?->setTimezone($tz)->format('Y-m-d H:i'),
        'driver_name' => $of->driverName,
        default => $of->{$row},
    };
    $latin = ['certificate_no', 'issued_on', 'volume_l', 'seals', 'left_at', 'plate'];
    $rows = array_filter(['certificate_no', 'issued_on', 'net_kg', 'volume_l', 'seals', 'left_at', 'driver_name', 'plate', 'product', 'consignee'],
        fn (string $row): bool => $value($facts, $row) !== null || $value($photo, $row) !== null || in_array($row, ['certificate_no', 'issued_on', 'net_kg'], true));
    $same = ['certificate_no' => 'number'];
@endphp
<div data-certificate="{{ $certificate?->status->value ?? 'none' }}" style="display: grid; gap: 1rem;">
    @if (! $certificate)
        <p style="font-size: .875rem; opacity: .75;">{{ __('certificates.hints.empty') }}</p>
    @else
        <p style="display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; font-size: .875rem;">
            <x-filament::badge :color="$certificate->status->getColor()">{{ $certificate->status->getLabel() }}</x-filament::badge>
            <span style="opacity: .75;">{{ $certificate->basis->getLabel() }}@if ($certificate->confirmed_at) · {{ __('certificates.fields.confirmed_at') }} <bdi dir="ltr">{{ $certificate->confirmed_at->setTimezone($tz)->format('Y-m-d H:i') }}</bdi>@endif @if ($certificate->confirmer) · {{ $certificate->confirmer->name }}@endif</span>
        </p>
        @if ($certificate->problems->isNotEmpty())
            <ul data-problems style="margin: 0; padding-inline-start: 1.125rem; list-style: disc; font-size: .875rem; font-weight: 500; color: var(--warning-700);">
                @foreach ($certificate->problems as $problem)
                    <li>{{ $problem->label() }}</li>
                @endforeach
            </ul>
        @endif
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: .875rem;">
                @if ($photo)
                    <thead>
                        <tr>
                            <td></td>
                            <th scope="col" style="padding: .375rem .5rem; text-align: start; font-weight: 600;">{{ $certificate->basis->getLabel() }}</th>
                            <th scope="col" style="padding: .375rem .5rem; text-align: start; font-weight: 600;">{{ __('certificates.hints.compare') }}</th>
                        </tr>
                    </thead>
                @endif
                <tbody>
                    @foreach ($rows as $row)
                        @php($isOther = in_array($same[$row] ?? $row, $differs, true))
                        <tr data-row="{{ $row }}" @if ($isOther) data-differs @endif style="border-top: 1px solid var(--gray-200);">
                            <th scope="row" style="padding: .5rem; text-align: start; font-weight: 400; opacity: .75; white-space: nowrap;">{{ __('certificates.fields.'.$row) }}</th>
                            @foreach ($photo ? [$facts, $photo] : [$facts] as $of)
                                <td style="padding: .5rem; {{ $isOther ? 'font-weight: 700; color: var(--warning-700);' : 'font-weight: 500;' }}">@if ($value($of, $row) === null) — @elseif (in_array($row, $latin, true)) <bdi dir="ltr">{{ $value($of, $row) }}</bdi> @else {{ $value($of, $row) }} @endif</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($certificate->raw)
            <details style="font-size: .875rem;">
                <summary style="cursor: pointer;">{{ __('certificates.fields.other') }}</summary>
                <dl style="display: grid; grid-template-columns: auto 1fr; gap: .25rem 1rem; margin-top: .5rem;">
                    @foreach ($certificate->raw as $heading => $text)
                        <dt style="opacity: .75;">{{ $heading }}</dt><dd><bdi>{{ $text }}</bdi></dd>
                    @endforeach
                </dl>
            </details>
        @endif
    @endif
    @if ($paper)
        <p style="display: flex; flex-wrap: wrap; gap: .5rem; font-size: .875rem;">
            <a href="{{ route('filament.admin.shipment-paper', $paper) }}" target="_blank" rel="noopener" data-photo style="text-decoration: underline; font-weight: 600;">{{ __('certificates.actions.open_photo') }}</a>
            <span style="opacity: .75;">{{ $paper->source->label() }} · <bdi dir="ltr">{{ $paper->created_at->setTimezone($tz)->format('Y-m-d H:i') }}</bdi></span>
            @if (! $paper->values && ! $paper->isBeingRead())
                <span style="opacity: .75;">{{ __('certificates.hints.unread') }}</span>
            @endif
        </p>
    @endif
</div>
