{{--
    Admin: what arrived at the customer, beside what was loaded. Inline styles only: the admin
    uses Filament's compiled CSS, not the site's.
--}}
@php
    use App\Enums\ShipmentPaperKind;
    use App\Enums\ShipmentStatus;
    use App\Settings\LogisticsSettings;
    use App\Support\Weight;

    $trip = $getRecord();
    $receipt = $trip->paper(ShipmentPaperKind::Receipt);
    $time = fn ($at): string => $at->setTimezone($tz)->format('Y-m-d H:i');
    $shortage = $trip->shortageKg();
    $isTooShort = $shortage !== null && $trip->shortagePercent() > app(LogisticsSettings::class)->shortage_percent;
    $state = match (true) {
        $trip->delivery_confirmed_at !== null => 'confirmed',
        $trip->isDelivered() || $trip->status === ShipmentStatus::Arrived => 'waiting',
        default => 'not_yet',
    };
    $rows = $state !== 'confirmed' ? [] : array_filter([
        'loaded_kg' => $trip->certificate?->net_kg ? Weight::label($trip->certificate->net_kg) : null,
        'received_kg' => $trip->received_kg === null ? __('shipments.delivery.not_weighed') : Weight::label($trip->received_kg),
        'shortage' => match (true) {
            $shortage === null || $shortage === 0 => null,
            $shortage < 0 => __('shipments.delivery.more', ['kg' => number_format(-$shortage)]),
            default => __('shipments.delivery.short_by', ['kg' => number_format($shortage), 'percent' => $trip->shortagePercent()]),
        },
        'seals_intact' => $trip->seals_intact === null ? null : __('shipments.delivery.seals_'.($trip->seals_intact ? 'intact' : 'broken')),
        'delivery_note' => $trip->delivery_note,
        'confirmed' => implode(' · ', array_filter([$trip->deliveryConfirmer?->name, $time($trip->delivery_confirmed_at)])),
    ]);
    $bad = array_filter(['shortage' => $isTooShort, 'seals_intact' => $trip->seals_intact === false]);
@endphp
<div data-delivery="{{ $state }}" style="display: grid; gap: 1rem; font-size: .875rem;">
    @if ($state !== 'confirmed')
        <p style="opacity: .75;">{{ __("shipments.delivery.{$state}") }}</p>
    @endif
    @if ($trip->delivered_at)
        <p>{{ __('shipments.fields.delivered_at') }}: <bdi dir="ltr" style="font-weight: 500;">{{ $time($trip->delivered_at) }}</bdi></p>
    @endif
    @if ($rows)
        <table style="width: 100%; border-collapse: collapse;">
            <tbody>
                @foreach ($rows as $row => $text)
                    <tr data-row="{{ $row }}" @if (isset($bad[$row])) data-bad @endif style="border-top: 1px solid var(--gray-200);">
                        <th scope="row" style="padding: .5rem; text-align: start; font-weight: 400; opacity: .75; white-space: nowrap;">{{ __("shipments.fields.{$row}") }}</th>
                        <td style="padding: .5rem; {{ isset($bad[$row]) ? 'font-weight: 700; color: var(--danger-700);' : 'font-weight: 500;' }}">{{ $text }}@if ($row === 'shortage' && $isTooShort) · {{ __('shipments.delivery.too_short') }}@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @if ($receipt)
        <p style="display: flex; flex-wrap: wrap; gap: .5rem;">
            <a href="{{ route('filament.admin.shipment-paper', $receipt) }}" target="_blank" rel="noopener" data-receipt style="text-decoration: underline; font-weight: 600;">{{ __('shipments.actions.open_receipt') }}</a>
            <span style="opacity: .75;">{{ $receipt->source->label() }} · <bdi dir="ltr">{{ $time($receipt->created_at) }}</bdi></span>
        </p>
    @elseif ($trip->isDelivered())
        <p data-no-receipt style="font-weight: 500; color: var(--warning-700);">{{ __('shipments.delivery.no_receipt') }}</p>
    @endif
</div>
