{{--
    Admin: ورقة القبان of a shipment, what does not fit, and its photo. Inline styles only: the
    admin uses Filament's compiled CSS, not the site's.
--}}
@php
    use App\Enums\ShipmentPaperKind;
    use App\WeighSlips\SlipChecks;

    $trip = $getRecord();
    $slip = $trip->weighSlip;
    $paper = $trip->paper(ShipmentPaperKind::WeighSlip);
    $problems = $slip ? app(SlipChecks::class)->problems($trip, $slip) : [];
    $rows = $slip ? array_filter([
        'slip_no' => $slip->slip_no, 'weighed_on' => $slip->weighed_on?->toDateString(),
        ...array_map(fn (?int $kg): ?string => $kg === null ? null : number_format($kg), $slip->only(['empty_kg', 'total_kg', 'net_kg'])),
        'driver_name' => $slip->driver_name, 'plate' => $slip->plate,
    ]) : [];
@endphp
<div data-weigh-slip="{{ $slip === null ? 'none' : ($slip->isConfirmed() ? 'confirmed' : 'waiting') }}" style="display: grid; gap: 1rem; font-size: .875rem;">
    @if ($slip === null)
        <p style="opacity: .75;">{{ __('weighing.hints.empty') }}</p>
    @else
        <p style="display: flex; flex-wrap: wrap; gap: .5rem; align-items: center;">
            <x-filament::badge :color="$slip->isConfirmed() ? 'success' : 'warning'">{{ __('weighing.status.'.($slip->isConfirmed() ? 'confirmed' : 'waiting')) }}</x-filament::badge>
            @if ($slip->confirmed_at)
                <span style="opacity: .75;">{{ $slip->confirmer?->name }} · <bdi dir="ltr">{{ $slip->confirmed_at->setTimezone($tz)->format('Y-m-d H:i') }}</bdi></span>
            @endif
        </p>
        @if ($problems !== [])
            <ul data-problems style="margin: 0; padding-inline-start: 1.125rem; list-style: disc; font-weight: 500; color: var(--warning-700);">
                @foreach ($problems as $problem)
                    <li>{{ $problem->label() }}</li>
                @endforeach
            </ul>
        @endif
        <table style="width: 100%; border-collapse: collapse;">
            @foreach ($rows as $row => $value)
                <tr data-row="{{ $row }}" style="border-top: 1px solid var(--gray-200);">
                    <th scope="row" style="padding: .5rem; text-align: start; font-weight: 400; opacity: .75; white-space: nowrap;">{{ __('weighing.fields.'.$row) }}</th>
                    <td style="padding: .5rem; font-weight: {{ $row === 'net_kg' ? 700 : 500 }};"><bdi @if ($row !== 'driver_name') dir="ltr" @endif>{{ $value }}</bdi></td>
                </tr>
            @endforeach
        </table>
        <p style="opacity: .75;">{{ __('weighing.hints.counts') }}</p>
    @endif
    @if ($paper)
        <p style="display: flex; flex-wrap: wrap; gap: .5rem;">
            <a href="{{ route('filament.admin.shipment-paper', $paper) }}" target="_blank" rel="noopener" data-photo style="text-decoration: underline; font-weight: 600;">{{ __('certificates.actions.open_photo') }}</a>
            <span style="opacity: .75;">{{ $paper->source->label() }} · <bdi dir="ltr">{{ $paper->created_at->setTimezone($tz)->format('Y-m-d H:i') }}</bdi></span>
            @if (! $paper->values && ! $paper->isBeingRead())
                <span style="opacity: .75;">{{ __('certificates.hints.unread') }}</span>
            @endif
        </p>
    @endif
</div>
