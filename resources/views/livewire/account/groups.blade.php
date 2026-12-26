@use('App\Enums\ShipmentStatus')
@use('App\Livewire\Account\Groups')
<div class="flex flex-col gap-s-6" data-account-page="groups">
    <div class="flex flex-col gap-s-1">
        <h2 class="heading heading-sub text-h4">{{ __('partners.pages.groups') }}</h2>
        <p class="max-w-text text-sm text-ink-muted">{{ __('partners.groups.text') }}</p>
    </div>
    @if ($sites->isEmpty())
        <x-account.alert>{{ __('partners.trucks.no_site') }}</x-account.alert>
    @elseif ($groups->isEmpty())
        <x-empty-state icon="user" :title="__('partners.groups.none')" :text="__('partners.groups.none_text')" />
    @endif

    @if ($groups->isNotEmpty())
        <ul class="flex flex-col gap-s-4">
            @foreach ($groups as $id => ['order' => $order, 'trips' => $trips])
                <li wire:key="group-{{ $id }}" class="flex flex-col gap-s-4 rounded-md border border-border bg-surface p-s-5" data-group="{{ $id }}">
                    <dl class="grid grid-cols-2 gap-s-4 md:grid-cols-4">
                        <x-account.fact :label="__('partners.groups.company')" class="col-span-2">{{ Groups::buyer($order) }}</x-account.fact>
                        <x-account.fact :label="__('partners.groups.product')">{{ $order?->product->localized('name')->text ?? $trips->map(fn ($trip) => $trip->product->localized('name')->text)->unique()->implode(' · ') }}</x-account.fact>
                        @if ($order)<x-account.fact :label="__('partners.groups.order')"><bdi dir="ltr">{{ $order->reference }}</bdi></x-account.fact>@endif
                    </dl>
                    @if ($trips->isEmpty())
                        <p class="text-sm text-ink-muted" data-empty>{{ __('partners.groups.waiting') }}</p>
                    @else
                    <x-button class="self-start" icon="download" wire:click="download({{ $id }})" wire:loading.attr="disabled" wire:target="download({{ $id }})" data-download>{{ __('partners.groups.download', ['count' => $trips->unique('driver_id')->count()]) }}</x-button>
                    <p wire:loading wire:target="download({{ $id }})" class="text-xs text-ink-muted" role="status">{{ __('partners.groups.preparing') }}</p>
                    <ul class="flex flex-col divide-y divide-border border-t border-border" aria-label="{{ __('partners.groups.names') }}">
                        @foreach ($trips as $trip)
                            <li wire:key="coming-{{ $trip->id }}" class="flex flex-wrap items-center justify-between gap-s-3 py-s-3" data-coming="{{ $trip->tracking_no }}">
                                <span class="flex min-w-0 flex-col gap-0.5">
                                    <span class="text-sm font-semibold wrap-anywhere">{{ $trip->driver?->full_name }}</span>
                                    <span class="text-xs text-ink-muted"><bdi dir="ltr">{{ $trip->plate }}</bdi>@if ($trip->planned_loading_on) · {{ __('partners.trucks.day') }} <bdi dir="ltr">{{ $trip->planned_loading_on->format('Y-m-d') }}</bdi>@endif</span>
                                </span>
                                <x-badge :variant="$trip->status === ShipmentStatus::AtLoading ? 'success' : 'info'">{{ __('partners.trucks.'.($trip->status === ShipmentStatus::AtLoading ? 'here' : 'coming')) }}</x-badge>
                            </li>
                        @endforeach
                    </ul>
                    @endif
                </li>
            @endforeach
        </ul>
        <p class="max-w-text text-xs text-ink-muted">{{ __('partners.groups.private') }}</p>
    @endif
</div>
