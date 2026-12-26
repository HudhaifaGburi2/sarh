@use('App\Loads\GroupMessage')
@use('App\Merchants\MerchantOrders')
@use('App\Shipments\ExpectedArrival')
@use('App\Support\Weight')
<div class="flex flex-col gap-s-6" data-account-page="orders">
    <h2 class="heading heading-sub text-h4">{{ __('partners.pages.orders') }}</h2>
    @forelse ($orders as $order)
        @php
            $done = MerchantOrders::progress($order);
            $share = fn (int $kg): float => min(100, round(100 * $kg / max(1, $order->quantity_kg), 1));
            [$past, $now] = $order->shipments->partition(fn ($trip): bool => $trip->isDelivered() && $trip->delivery_confirmed_at !== null);
        @endphp
        <section class="flex flex-col gap-s-5 rounded-lg border border-border bg-surface p-s-5 md:p-s-6" data-order="{{ $order->reference }}" aria-labelledby="order-{{ $order->id }}">
            <div class="flex flex-wrap items-start justify-between gap-s-3">
                <div class="flex flex-col gap-s-1">
                    <h3 id="order-{{ $order->id }}" class="text-lg font-semibold">{{ $order->product->localized('name')->text }} · {{ Weight::label($order->quantity_kg) }}</h3>
                    <p class="text-sm text-ink-muted">
                        <bdi dir="ltr">{{ $order->reference }}</bdi>@if ($order->contract_reference) · {{ __('partners.orders.contract') }} <bdi dir="ltr" data-contract>{{ $order->contract_reference }}</bdi>@endif@if ($order->destination) · {{ __('partners.orders.to', ['place' => GroupMessage::place($order->destination, app()->getLocale())]) }}@endif
                    </p>
                </div>
                <x-badge :variant="['completed' => 'success', 'cancelled' => 'neutral'][$order->status->value] ?? 'info'">{{ $order->status->getLabel() }}</x-badge>
            </div>

            {{-- The bar says at a glance what the three numbers under it say exactly. --}}
            <div class="flex flex-col gap-s-3">
                <div class="flex h-3 overflow-hidden rounded-pill bg-surface-alt" role="img"
                    aria-label="{{ __('partners.orders.progress', ['delivered' => Weight::label($done['delivered']), 'moving' => Weight::label($done['moving']), 'total' => Weight::label($order->quantity_kg)]) }}">
                    <span class="bg-teal-600" style="width: {{ $share($done['delivered']) }}%"></span>
                    <span class="bg-amber-400" style="width: {{ min(100 - $share($done['delivered']), $share($done['moving'])) }}%"></span>
                </div>
                <dl class="flex flex-wrap gap-x-s-6 gap-y-s-3">
                    @foreach (['delivered' => 'bg-teal-600', 'moving' => 'bg-amber-400', 'left' => 'bg-surface-alt ring-1 ring-inset ring-border'] as $part => $colour)
                        <x-account.fact :label="__('partners.orders.'.$part)" :swatch="$colour">{{ Weight::label($part === 'left' ? max(0, $order->quantity_kg - $done['delivered'] - $done['moving']) : $done[$part]) }}</x-account.fact>
                    @endforeach
                </dl>
            </div>

            @if ($order->shipments->isEmpty())
                <p class="text-sm text-ink-muted">{{ __('partners.orders.no_trucks') }}</p>
            @else
                <p class="text-sm">{{ __('partners.orders.trucks', ['done' => $done['trucks_delivered'], 'total' => $done['trucks']]) }}</p>
            @endif

            @foreach (['on_way' => $now, 'arrived' => $past] as $group => $trips)
                @continue($trips->isEmpty())
                <details @if ($group === 'on_way') open @endif class="group" data-trucks="{{ $group }}">
                    <summary class="flex min-h-11 cursor-pointer items-center gap-s-2 text-sm font-semibold">
                        <x-icon name="chevron-down" :size="18" class="transition-transform group-open:rotate-180" />{{ __('partners.orders.'.$group, ['count' => $trips->count()]) }}
                    </summary>
                    <ul class="flex flex-col">
                        @foreach ($trips as $trip)
                            @php($expected = ExpectedArrival::of($trip))
                            <li class="border-t border-border">
                                <a href="{{ route('account.truck', [$company, $trip->tracking_no]) }}" wire:navigate class="flex flex-wrap items-center justify-between gap-x-s-4 gap-y-s-2 py-s-3 hover:bg-surface-alt" data-truck="{{ $trip->tracking_no }}">
                                    <span class="flex flex-col gap-0.5">
                                        <bdi dir="ltr" class="self-start text-sm font-semibold">{{ $trip->tracking_no }}</bdi>
                                        <span class="text-xs text-ink-muted">
                                            @if ($order->bringsTrucks() && $trip->driver){{ $trip->driver->full_name }} · @endif@if ($trip->plate)<bdi dir="ltr">{{ $trip->plate }}</bdi> · @endif{{ Weight::label($trip->received_kg ?? $trip->loadedKg() ?? $trip->planned_kg) }}
                                        </span>
                                    </span>
                                    <span class="flex flex-wrap items-center gap-s-3">
                                        @if ($expected)
                                            <span class="text-xs text-ink-muted">{{ __('partners.orders.expected', ['day' => $expected->day->locale(app()->getLocale() === 'ar' ? 'ar_IQ' : 'en')->translatedFormat('j F')]) }}</span>
                                        @endif
                                        @if (in_array($trip->status, [\App\Enums\ShipmentStatus::Arrived, \App\Enums\ShipmentStatus::Delivered], true) && ! $trip->delivery_confirmed_at)
                                            <span class="text-xs font-semibold text-link">{{ __('partners.orders.confirm') }}</span>
                                        @endif
                                        <x-account.status :status="$trip->status" />
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endforeach
        </section>
    @empty
        <x-empty-state icon="package" :title="__('partners.orders.none')" :text="__('partners.orders.none_text')">
            <x-button :href="route('account.page', [$company, 'requests'])">{{ __('partners.pages.requests') }}</x-button>
        </x-empty-state>
    @endforelse
</div>
