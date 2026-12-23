{{--
    Admin: the driver's fee and every payment of it, voided ones struck through. Inline styles
    only: the admin uses Filament's compiled CSS, not the site's.
--}}
@php
    use App\Support\Money;

    $trip = $getRecord();
    $state = $trip->payState();
    $payments = $trip->payments()->with('creator')->get();
    $figures = $trip->driver_fee === null ? [] : ['fee' => $trip->driver_fee, 'paid' => $trip->driver_paid, 'left' => bccomp($trip->owed(), '0', 2) > 0 ? $trip->owed() : '0.00'];
@endphp
<div data-pay="{{ $state->value }}" style="display: grid; gap: 1rem; font-size: .875rem;">
    <div style="display: flex; flex-wrap: wrap; gap: .75rem 2rem; align-items: end;">
        @foreach ($figures as $name => $amount)
            <p data-figure="{{ $name }}"><span style="display: block; opacity: .75;">{{ __("pay.fields.{$name}") }}</span><bdi dir="ltr" style="font-size: 1.125rem; font-weight: 600;">{{ Money::text($amount, $trip->driver_fee_currency) }}</bdi></p>
        @endforeach
        <x-filament::badge :color="$state->getColor()">{{ $state->getLabel() }}</x-filament::badge>
    </div>
    @if ($trip->driver_rate !== null)
        <p data-by-ton="{{ $trip->isFeeEstimated() ? 'estimate' : 'weighed' }}"><bdi dir="ltr">{{ $trip->feeText() }}</bdi>@if ($trip->isFeeEstimated())<br><span style="opacity: .75;">{{ __('pay.hints.estimate') }}</span>@endif</p>
    @endif
    @if (bccomp($trip->unpaid(), '0', 2) < 0)
        <p data-overpaid style="font-weight: 600; color: var(--danger-700);">{{ __('pay.hints.overpaid', ['amount' => \App\Support\Money::text(bcsub('0', $trip->unpaid(), 2), $trip->driver_fee_currency)]) }}</p>
    @endif
    @if ($trip->carrier)
        <p style="opacity: .75;">{{ __('pay.hints.company', ['company' => $trip->carrier->name]) }}</p>
    @endif
    @if ($payments->isEmpty())
        <p style="opacity: .75;">{{ __($figures ? 'pay.hints.none' : 'pay.hints.no_fee') }}</p>
    @else
        <ul style="display: grid; gap: .5rem; margin: 0; padding: 0; list-style: none;">
            @foreach ($payments as $payment)
                <li data-payment="{{ $payment->isVoid() ? 'void' : 'counted' }}" style="border-top: 1px solid var(--gray-200); padding-top: .5rem;">
                    <p @style(['font-weight: 600', 'text-decoration: line-through; opacity: .6' => $payment->isVoid()])><bdi dir="ltr">{{ Money::text($payment->amount, $payment->currency) }}</bdi> · {{ $payment->method->getLabel() }}@if ($payment->reference) · <bdi>{{ $payment->reference }}</bdi>@endif</p>
                    <p style="opacity: .75;"><bdi dir="ltr">{{ $payment->paid_on->format('Y-m-d') }}</bdi>@if ($payment->creator) · {{ $payment->creator->name }}@endif @if ($payment->note) · {{ $payment->note }}@endif</p>
                    @if ($payment->isVoid())
                        <p style="font-weight: 500; color: var(--danger-700);">{{ __('pay.fields.voided') }}: {{ $payment->void_reason }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
