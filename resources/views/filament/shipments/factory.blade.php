{{--
    Admin: what we owe the factory for this truck. Inline styles only: the admin uses Filament's
    compiled CSS, not the site's.
--}}
@php
    use App\Support\Money;

    $trip = $getRecord();
    $net = $trip->weighSlip?->isConfirmed() ? $trip->weighSlip->net_kg : null;
    $rows = array_filter([
        'rate' => $trip->factory_rate === null ? null : Money::text($trip->factory_rate, 'USD'),
        'net' => $net === null ? null : number_format($net),
        'less' => $trip->factory_less_kg > 0 ? number_format($trip->factory_less_kg) : null,
        'counted' => $net !== null && $trip->factory_less_kg > 0 ? number_format($net - $trip->factory_less_kg) : null,
        'due' => $trip->factory_due === null ? null : Money::text($trip->factory_due, 'USD'),
    ]);
@endphp
<div data-factory="{{ $trip->factory_due === null ? 'open' : 'known' }}" style="display: grid; gap: .75rem; font-size: .875rem;">
    @if ($trip->factory_due === null)
        <p style="opacity: .75;">{{ __($trip->factory_rate === null ? 'factory_pay.hints.no_rate' : 'factory_pay.hints.no_weight') }}</p>
    @endif
    @if ($trip->factory_rate !== null)
        <table style="width: 100%; border-collapse: collapse;">
            @foreach ($rows as $row => $value)
                <tr data-row="{{ $row }}" style="border-top: 1px solid var(--gray-200);">
                    <th scope="row" style="padding: .5rem; text-align: start; font-weight: 400; opacity: .75;">{{ __('factory_pay.fields.'.$row) }}</th>
                    <td style="padding: .5rem; font-weight: {{ $row === 'due' ? 700 : 500 }};"><bdi dir="ltr">{{ $value }}</bdi></td>
                </tr>
            @endforeach
        </table>
    @endif
</div>
