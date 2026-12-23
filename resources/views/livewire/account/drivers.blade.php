@use('App\Enums\DriverStatus')
<div class="flex flex-col gap-s-5" data-account-page="drivers">
    <div class="flex flex-wrap items-center justify-between gap-s-4">
        <div class="flex max-w-text flex-col gap-s-1">
            <h2 class="heading heading-sub text-h4">{{ __('partners.pages.drivers') }}</h2>
            <p class="text-sm text-ink-muted">{{ __('partners.drivers.text') }}</p>
        </div>
        <x-button variant="whatsapp" :href="$invite" target="_blank" rel="noopener">{{ __('partners.drivers.invite') }}</x-button>
    </div>
    @if ($drivers->isEmpty())
        <x-empty-state icon="user" :title="__('partners.drivers.none')" :text="__('partners.drivers.text')" />
    @else
        <ul class="grid gap-s-3 md:grid-cols-2">
            @foreach ($drivers as $driver)
                @php
                    $trip = $driver->shipments->first();
                    $expiry = $driver->nextExpiry();
                    $isOver = $expiry && $expiry[1]->isBefore(now(config('sarh.display_timezone'))->startOfDay());
                    [$state, $variant] = match (true) { $driver->status !== DriverStatus::Approved => ['pending', 'warning'], $trip !== null => ['busy', 'info'], default => ['free', 'success'] };
                @endphp
                <li class="flex flex-col gap-s-3 rounded-md border border-border bg-surface p-s-5" data-driver="{{ $driver->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-s-3">
                        <div class="flex flex-col gap-0.5">
                            <p class="text-md font-semibold">{{ $driver->full_name }}</p>
                            <p class="text-sm text-ink-muted">@if ($driver->vehicle)<bdi dir="ltr">{{ $driver->vehicle->plate() }}</bdi>@else{{ __('partners.drivers.no_truck') }}@endif</p>
                        </div>
                        <x-badge :variant="$variant" data-state="{{ $state }}">{{ __('partners.drivers.'.$state) }}</x-badge>
                    </div>
                    @if ($trip)<p class="text-sm"><bdi dir="ltr">{{ $trip->tracking_no }}</bdi> · {{ $trip->status->label() }}</p>@endif
                    @if ($expiry)
                        <p @class(['text-xs', 'text-ink-muted' => ! $isOver, 'font-semibold text-danger' => $isOver])>{{ __('partners.drivers.'.($isOver ? 'expired' : 'expires'), ['paper' => __('logistics.expiry.'.$expiry[0]), 'day' => $expiry[1]->format('Y-m-d')]) }}</p>
                    @endif
                    @if ($driver->user->phone_e164)
                        <a href="tel:{{ $driver->user->phone_e164 }}" class="link inline-flex min-h-11 items-center gap-s-2 self-start text-sm font-semibold"><x-icon name="phone" :size="16" /><bdi dir="ltr">{{ \App\Support\Phone::international($driver->user->phone_e164) }}</bdi></a>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    <a href="{{ $help }}" class="link inline-flex min-h-11 items-center self-start text-sm font-semibold">{{ __('partners.drivers.help') }}</a>
</div>
