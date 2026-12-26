@use('App\Enums\PlaceStatus')
@use('App\Http\Resources\DriverLoadResource')
@use('App\Loads\GroupMessage')
@use('App\Loads\LoadBoard')
@use('App\Support\Weight')
@php
    $locale = app()->getLocale();
@endphp
<div class="flex flex-col gap-s-5" data-account-page="loads" wire:poll.60s.visible>
    <h2 class="heading heading-sub text-h4">{{ __('partners.pages.loads') }}</h2>
    @unless ($hasDrivers)
        <x-account.alert>{{ __('partners.drivers.none') }}. {{ __('partners.drivers.text') }}</x-account.alert>
    @endunless
    @error('load') <x-account.alert role="alert">{{ $message }}</x-account.alert> @enderror
    @forelse ($loads as $load)
        @php
            $free = $load->freePlaces();
            $pay = DriverLoadResource::pay($load->driver_fee, $load->driver_fee_currency, $load->driver_rate);
        @endphp
        <section wire:key="load-{{ $load->id }}" class="flex flex-col gap-s-4 rounded-lg border border-border bg-surface p-s-5 md:p-s-6" data-load="{{ $load->id }}">
            <div class="flex flex-wrap items-start justify-between gap-s-3">
                <div class="flex flex-col gap-s-1">
                    <h3 class="text-lg font-semibold">{{ $load->product->localized('name')->text }}</h3>
                    <p class="text-sm">{{ __('partners.truck.from_to', ['from' => GroupMessage::place($load->loadingSite, $locale), 'to' => GroupMessage::place($load->destination, $locale)]) }}</p>
                    <p class="text-sm text-ink-muted">{{ __('partners.loads.loading', ['dates' => GroupMessage::dates($load, $locale)]) }} · {{ __('partners.loads.each', ['tons' => Weight::label($load->planned_kg_per_truck)]) }}</p>
                </div>
                <div class="flex flex-col gap-s-2 sm:items-end">
                    <x-badge class="self-start sm:self-end" :variant="$free > 0 ? 'success' : 'neutral'">{{ trans_choice('partners.loads.free', $free) }}</x-badge>
                    <span class="text-xs text-ink-muted">{{ __('partners.loads.number', ['number' => $load->id]) }}</span>
                </div>
            </div>
            <p class="text-md font-semibold">{{ $pay ? __('partners.loads.pay', ['pay' => $pay['text']]) : __('partners.loads.no_pay') }}</p>
            @if ($load->note)<p dir="auto" class="text-sm">{{ $load->note }}</p>@endif

            @if ($load->places->isNotEmpty())
                <div class="flex flex-col">
                    <h4 class="pb-s-2 text-sm font-semibold">{{ __('partners.loads.yours') }}</h4>
                    @foreach ($load->places as $place)
                        <div wire:key="place-{{ $place->id }}" x-data="{ sure: false }" class="flex flex-wrap items-center justify-between gap-s-3 border-t border-border py-s-3" data-place="{{ $place->status->value }}">
                            <div class="flex flex-col gap-0.5">
                                <span class="text-sm font-semibold">{{ $place->driver->full_name }}</span>
                                <span class="text-xs text-ink-muted">
                                    @if ($place->isOfferOpen())
                                        {{ __('partners.loads.offer', ['time' => $place->offer_expires_at->copy()->timezone(config('sarh.display_timezone'))->format('H:i')]) }}
                                    @elseif ($place->status === PlaceStatus::Waiting)
                                        {{ __('partners.loads.position', ['number' => LoadBoard::position($place)]) }}
                                    @elseif ($place->shipment)
                                        <bdi dir="ltr">{{ $place->shipment->tracking_no }}</bdi> · {{ $place->shipment->status->label() }}
                                    @endif
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-s-2">
                                @if ($place->isOfferOpen())
                                    <x-button size="sm" wire:click="accept({{ $place->id }})" wire:loading.attr="disabled">{{ __('partners.loads.answer_yes') }}</x-button>
                                @endif
                                @if ($place->status !== PlaceStatus::Taken || $place->shipment?->status->isBeforeLoading())
                                    <x-button variant="ghost" size="sm" x-show="!sure" x-on:click="sure = true" data-give-up>{{ __('partners.loads.give_up') }}</x-button>
                                    <span x-show="sure" x-cloak class="flex flex-wrap items-center gap-s-2">
                                        <span class="text-sm">{{ __('partners.loads.sure') }}@if ($place->status === PlaceStatus::Taken && $isLate($load)) {{ __('partners.loads.late') }}@endif</span>
                                        <x-button variant="secondary" size="sm" wire:click="leave({{ $place->id }})" wire:loading.attr="disabled" data-give-up-yes>{{ __('partners.loads.yes') }}</x-button>
                                        <x-button variant="ghost" size="sm" x-on:click="sure = false">{{ __('partners.loads.no') }}</x-button>
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($open === $load->id)
                <form wire:submit="{{ $free > 0 ? 'take' : 'wait' }}" class="flex flex-col gap-s-4 border-t border-border pt-s-4" data-choose>
                    @if ($choices === [])
                        <p class="text-sm">{{ __('partners.loads.no_drivers') }}</p>
                    @else
                        <fieldset class="flex flex-col gap-s-2">
                            <legend class="pb-s-2 text-sm font-semibold">{{ __('partners.loads.who') }}</legend>
                            @foreach ($choices as ['driver' => $person, 'refusal' => $refusal])
                                <label wire:key="choice-{{ $person->id }}" class="flex min-h-11 cursor-pointer items-start gap-s-3 rounded-sm border-[1.5px] border-border p-s-3 has-checked:border-teal-600 has-checked:bg-teal-100/50 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus has-disabled:cursor-not-allowed has-disabled:bg-surface-alt">
                                    <input type="radio" name="driver" value="{{ $person->id }}" wire:model="driver" @disabled($refusal !== null) class="mt-1 size-5 shrink-0 accent-teal-600">
                                    <span class="flex flex-col gap-0.5">
                                        <span class="text-sm font-semibold">{{ $person->full_name }}@if ($person->vehicle) · <bdi dir="ltr" class="font-normal">{{ $person->vehicle->plate() }}</bdi>@endif</span>
                                        @if ($refusal)<span class="text-xs text-ink-muted">{{ $refusal }}</span>@endif
                                    </span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endif
                    @error('driver') <p class="text-xs font-medium text-danger" role="alert">{{ $message }}</p> @enderror
                    <div class="flex flex-wrap gap-s-3">
                        @if ($choices !== [])<x-button type="submit" wire:loading.attr="disabled">{{ __('partners.loads.'.($free > 0 ? 'take' : 'wait')) }}</x-button>@endif
                        <x-button variant="ghost" wire:click="choose({{ $load->id }})">{{ __('partners.loads.close') }}</x-button>
                    </div>
                </form>
            @else
                <x-button :variant="$free > 0 ? 'primary' : 'ghost'" class="self-start" wire:click="choose({{ $load->id }})" data-pick>{{ __('partners.loads.'.($free > 0 ? 'pick_open' : 'pick_full')) }}</x-button>
            @endif
        </section>
    @empty
        <x-empty-state icon="route" :title="__('partners.loads.none')" :text="__('partners.loads.none_text')" />
    @endforelse
</div>
