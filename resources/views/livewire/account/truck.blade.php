@use('App\Loads\GroupMessage')
@use('App\Support\Weight')
@php($shortage = $trip->shortageKg())
<div class="flex flex-col gap-s-6" data-account-page="truck">
    <a href="{{ route('account.page', [$company, 'orders']) }}" wire:navigate class="link inline-flex min-h-11 items-center gap-s-2 self-start text-sm font-semibold">
        <x-icon name="arrow-right" :size="18" class="rotate-180" />{{ __('partners.truck.back') }}
    </a>
    <div class="flex flex-wrap items-center gap-s-3">
        <h2 class="heading heading-sub text-h4">{{ $trip->product->localized('name')->text }} · <bdi dir="ltr">{{ $trip->tracking_no }}</bdi></h2>
        <x-account.status :status="$trip->status" />
    </div>

    @if ($canConfirm)
        <form wire:submit="confirm" novalidate class="flex flex-col gap-s-5 rounded-lg border-2 border-accent bg-surface p-s-5 md:p-s-6" data-confirm>
            <div class="flex flex-col gap-s-1">
                <h3 class="text-lg font-semibold">{{ __('partners.truck.confirm_title') }}</h3>
                <p class="text-sm text-ink-muted">{{ __('partners.truck.confirm_text') }}</p>
            </div>
            <div class="flex max-w-md flex-col gap-s-2">
                <x-input name="received" wire:model="received" :label="__('partners.truck.weight')" :hint="__('partners.truck.weight_hint')" ltr inputmode="decimal" :disabled="$notWeighed" />
                <x-checkbox name="notWeighed" wire:model.live="notWeighed" :label="__('partners.truck.not_weighed')" />
            </div>
            <x-radio-tiles name="seals" wire:model="seals" :legend="__('partners.truck.seals_question')" columns="2" :options="['1' => __('partners.truck.yes'), '0' => __('partners.truck.no')]" />
            <x-textarea name="note" wire:model="note" :label="__('partners.truck.note')" rows="2" optional maxlength="300" />
            <x-button type="submit" size="lg" class="self-start" wire:loading.attr="disabled" wire:target="confirm">{{ __('partners.truck.send') }}</x-button>
        </form>
    @endif

    <div class="grid gap-s-6 lg:grid-cols-[3fr_2fr]">
        <section class="flex flex-col gap-s-4 rounded-lg border border-border bg-surface p-s-5 md:p-s-6">
            <h3 class="text-md font-semibold">{{ __('partners.truck.steps') }}</h3>
            <ol class="flex flex-col">
                @foreach ($steps as $step)
                    {{-- Nothing comes after the delivery, so it is done and not "now". --}}
                    @php($state = $step['state'] === 'now' && $trip->isDelivered() ? 'done' : $step['state'])
                    <li class="relative flex gap-s-4 pb-s-5 last:pb-0" data-step="{{ $step['stage']->value }}" data-state="{{ $state }}" @if ($state === 'now') aria-current="step" @endif>
                        @unless ($loop->last)
                            <span @class(['absolute start-[11px] top-6 bottom-0 w-0.5', 'bg-teal-600' => in_array($state, ['done', 'skipped'], true), 'bg-border' => ! in_array($state, ['done', 'skipped'], true)]) aria-hidden="true"></span>
                        @endunless
                        <span @class([
                            'relative inline-flex size-6 shrink-0 items-center justify-center rounded-pill',
                            'bg-teal-600 text-sand-50' => $state === 'done', 'bg-accent text-navy-900' => $state === 'now', 'border-2 border-border bg-surface' => in_array($state, ['todo', 'skipped'], true),
                        ]) aria-hidden="true">@if ($state === 'done')<x-icon name="check" :size="14" />@elseif ($state === 'now')<x-icon name="truck" :size="14" />@endif</span>
                        <span class="flex flex-col gap-0.5">
                            <span @class(['text-sm', 'font-semibold' => $state === 'now', 'text-ink-muted' => $state === 'todo'])>{{ $step['stage']->label() }}</span>
                            @if ($step['at'])
                                <x-day :at="$step['at']" time class="text-xs text-ink-muted" />
                            @elseif ($state === 'skipped')
                                <span class="text-xs text-ink-muted">{{ __('partners.truck.not_reported') }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ol>
        </section>

        <div class="flex flex-col gap-s-6">
            <section class="flex flex-col gap-s-4 rounded-lg border border-border bg-surface p-s-5 md:p-s-6">
                <h3 class="text-md font-semibold">{{ __('partners.truck.road') }}</h3>
                <p class="text-sm">{{ __('partners.truck.from_to', ['from' => GroupMessage::place($trip->loadingSite, app()->getLocale()), 'to' => GroupMessage::place($trip->destination, app()->getLocale())]) }}</p>
                <dl class="grid grid-cols-2 gap-s-4">
                    @if ($trip->order?->bringsTrucks() && $trip->driver)<x-account.fact :label="__('partners.truck.driver')" class="col-span-2" data-driver>{{ $trip->driver->full_name }}</x-account.fact>@endif
                    @if ($trip->plate)<x-account.fact :label="__('partners.truck.plate')"><bdi dir="ltr">{{ $trip->plate }}</bdi></x-account.fact>@endif
                    @if ($trip->trailer_plate)<x-account.fact :label="__('partners.truck.trailer')"><bdi dir="ltr">{{ $trip->trailer_plate }}</bdi></x-account.fact>@endif
                    @if ($trip->status->isLive() && $trip->status !== \App\Enums\ShipmentStatus::Arrived)
                        <x-account.fact :label="__('partners.truck.expected')" class="col-span-2" data-expected>
                            @if ($expected)
                                <x-day :at="$expected->day" />
                                @if ($expected->isUsual)<span class="block text-xs font-normal text-ink-muted">{{ __('partners.truck.usual') }}</span>@endif
                            @else
                                <span class="font-normal text-ink-muted">{{ __('partners.truck.no_day') }}</span>
                            @endif
                        </x-account.fact>
                    @endif
                </dl>
            </section>

            <section class="flex flex-col gap-s-4 rounded-lg border border-border bg-surface p-s-5 md:p-s-6">
                <h3 class="text-md font-semibold">{{ __('partners.truck.weights') }}</h3>
                <dl class="grid grid-cols-2 gap-s-4">
                    @if ($trip->loadedKg() !== null)
                        <x-account.fact :label="__('partners.truck.loaded')">{{ Weight::label($trip->loadedKg()) }}</x-account.fact>
                    @else
                        <x-account.fact :label="__('partners.truck.planned')">{{ Weight::label($trip->planned_kg) }}</x-account.fact>
                    @endif
                    @if ($trip->delivery_confirmed_at)
                        <x-account.fact :label="__('partners.truck.received')" data-received>{{ $trip->received_kg === null ? __('partners.truck.not_weighed_done') : Weight::label($trip->received_kg) }}</x-account.fact>
                        @if ($shortage !== null)
                            <x-account.fact :label="__('partners.truck.difference')" class="col-span-2">
                                {{ match (true) { $shortage > 0 => __('partners.truck.short', ['kg' => number_format($shortage), 'percent' => $trip->shortagePercent()]), $shortage < 0 => __('partners.truck.more', ['kg' => number_format(-$shortage)]), default => __('partners.truck.same') } }}
                            </x-account.fact>
                        @endif
                    @endif
                </dl>
                @if ($trip->delivery_confirmed_at)
                    <p class="text-sm" data-confirmed>{{ __('partners.truck.done', ['day' => $trip->delivery_confirmed_at->copy()->timezone(config('sarh.display_timezone'))->locale(app()->getLocale() === 'ar' ? 'ar_IQ' : 'en')->translatedFormat('j F')]) }}@if ($trip->seals_intact !== null) · {{ __('partners.truck.'.($trip->seals_intact ? 'seals_whole' : 'seals_broken')) }}@endif</p>
                @endif
            </section>

            <section class="flex flex-col gap-s-3 rounded-lg border border-border bg-surface p-s-5 md:p-s-6">
                <h3 class="text-md font-semibold">{{ __('partners.truck.papers') }}</h3>
                @if ($certificate)
                    <div class="flex flex-col gap-0.5" data-certificate>
                        <p class="text-sm">{{ __('partners.truck.certificate', ['number' => "\u{2066}{$certificate->certificate_no}\u{2069}", 'day' => $certificate->issued_on?->format('Y-m-d')]) }}</p>
                        @if ($certificate->seals !== [])<p class="text-xs text-ink-muted">{{ __('partners.truck.seals', ['seals' => "\u{2066}".implode(', ', $certificate->seals)."\u{2069}"]) }}</p>@endif
                    </div>
                @endif
                @if ($hasReceipt)
                    <a href="{{ route('account.receipt', [$company, $trip->tracking_no]) }}" target="_blank" rel="noopener" class="link inline-flex min-h-11 items-center gap-s-2 self-start text-sm font-semibold" data-receipt><x-icon name="image" :size="18" />{{ __('partners.truck.receipt') }}</a>
                @endif
                @unless ($certificate || $hasReceipt)
                    <p class="text-sm text-ink-muted">{{ __('partners.truck.no_papers') }}</p>
                @endunless
            </section>

            <x-button variant="whatsapp" :href="\App\Support\WhatsApp::link(__('partners.truck.help_message', ['tracking' => $trip->tracking_no]))" class="self-start">{{ __('partners.truck.help') }}</x-button>
        </div>
    </div>
</div>
