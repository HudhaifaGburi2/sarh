@use('App\Enums\PayState')
@use('App\Http\Resources\DriverLoadResource')
@use('App\Loads\GroupMessage')
@use('App\Support\Weight')
@php($money = fn (string $amount, string $currency): string => (string) DriverLoadResource::pay($amount, $currency)['text'])
<div class="flex flex-col gap-s-6" data-account-page="trips">
    <h2 class="heading heading-sub text-h4">{{ __('partners.pages.trips') }}</h2>
    @if ($live->isEmpty() && $past->isEmpty())
        <x-empty-state icon="banknote" :title="__('partners.trips.none')" :text="__('partners.trips.none_text')" />
    @else
        <div class="flex flex-col gap-s-1 rounded-lg bg-navy-900 p-s-5 text-sand-50 md:p-s-6" data-due>
            <p class="text-sm text-ink-inverse-muted">{{ __('partners.trips.due') }}</p>
            @forelse ($due as $sum)
                <p class="text-h4 font-semibold">{{ $money($sum['amount'], $sum['currency']) }} <span class="text-sm font-normal text-ink-inverse-muted">{{ trans_choice('partners.trips.due_trips', $sum['trips']) }}</span></p>
            @empty
                <p class="text-md">{{ __('partners.trips.due_none') }}</p>
            @endforelse
        </div>
        @foreach (['live' => $live, 'past' => $past] as $group => $trips)
            @continue($trips->isEmpty())
            <section class="flex flex-col gap-s-3" data-trips="{{ $group }}">
                <h3 class="text-md font-semibold">{{ __('partners.trips.'.$group) }}</h3>
                <ul class="flex flex-col gap-s-3">
                    @foreach ($trips as $trip)
                        @php($state = $trip->payState())
                        <li class="flex flex-col gap-s-4 rounded-md border border-border bg-surface p-s-5" data-trip="{{ $trip->tracking_no }}">
                            <div class="flex flex-wrap items-start justify-between gap-s-3">
                                <div class="flex flex-col gap-s-1">
                                    <p class="text-sm font-semibold">{{ $trip->driver?->full_name }}@if ($trip->plate) · <bdi dir="ltr">{{ $trip->plate }}</bdi>@endif</p>
                                    <p class="text-sm">{{ $trip->product->localized('name')->text }} · {{ __('partners.truck.from_to', ['from' => GroupMessage::place($trip->loadingSite, app()->getLocale()), 'to' => GroupMessage::place($trip->destination, app()->getLocale())]) }}</p>
                                    <p class="text-xs text-ink-muted"><bdi dir="ltr">{{ $trip->tracking_no }}</bdi> · {{ Weight::label($trip->loadedKg() ?? $trip->planned_kg) }}</p>
                                </div>
                                <x-account.status :status="$trip->status" />
                            </div>
                            <div class="flex flex-wrap items-end justify-between gap-s-4 border-t border-border pt-s-4">
                                <dl class="flex flex-wrap gap-x-s-6 gap-y-s-3">
                                    <x-account.fact :label="__('partners.trips.fee')">{{ $trip->driver_fee === null ? __('partners.trips.pay.none') : DriverLoadResource::pay($trip->driver_fee, $trip->driver_fee_currency, $trip->driver_rate, $trip->isFeeEstimated())['text'] }}</x-account.fact>
                                    @if (bccomp($trip->driver_paid, '0', 2) > 0)<x-account.fact :label="__('partners.trips.paid')">{{ $money($trip->driver_paid, $trip->driver_fee_currency) }}</x-account.fact>@endif
                                    @if (in_array($state, [PayState::Due, PayState::Part], true))<x-account.fact :label="__('partners.trips.left')">{{ $money($trip->unpaid(), $trip->driver_fee_currency) }}</x-account.fact>@endif
                                </dl>
                                @if ($state !== PayState::None)<x-badge :variant="['paid' => 'success', 'due' => 'warning', 'part' => 'warning'][$state->value] ?? 'neutral'" data-pay="{{ $state->value }}">{{ __('partners.trips.pay.'.$state->value) }}</x-badge>@endif
                            </div>
                            @foreach ($trip->payments->reject(fn ($payment): bool => $payment->isVoid()) as $payment)
                                <p class="text-xs text-ink-muted">{{ $payment->paid_on->format('Y-m-d') }} · {{ $money($payment->amount, $payment->currency) }} · {{ $payment->method->getLabel() }}@if ($payment->reference) · <bdi dir="ltr">{{ $payment->reference }}</bdi>@endif</p>
                            @endforeach
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        <x-pagination :paginator="$past" />
    @endif
</div>
