@use('App\Enums\ShipmentStatus')
@use('App\Support\Weight')
<div class="flex flex-col gap-s-6" data-account-page="trucks">
    <h2 class="heading heading-sub text-h4">{{ __('partners.pages.trucks') }}</h2>
    @if ($sites->isEmpty())
        <x-account.alert>{{ __('partners.trucks.no_site') }}</x-account.alert>
    @endif

    @if ($trucks->isEmpty() && ! $report)
        <x-empty-state icon="truck" :title="__('partners.trucks.none')" :text="__('partners.trucks.none_text')" />
    @endif

    @foreach ($trucks->groupBy('loading_site_id') as $group)
        <section class="flex flex-col gap-s-3" wire:key="site-{{ $group->first()->loading_site_id }}">
            @if ($sites->count() > 1)<h3 class="text-md font-semibold">{{ $group->first()->loadingSite->name }}</h3>@endif
            <ul class="flex flex-col gap-s-3">
                @foreach ($group as $trip)
                    @php
                        $written = $trip->certificate;
                        [$state, $variant] = match (true) {
                            $written !== null => ['checking', 'warning'], $trip->status === ShipmentStatus::AtLoading => ['here', 'success'],
                            $trip->status === ShipmentStatus::Assigned => ['coming', 'info'], default => ['gone', 'danger'],
                        };
                    @endphp
                    <li wire:key="truck-{{ $trip->id }}" class="flex flex-col gap-s-4 rounded-md border border-border bg-surface p-s-5" data-truck="{{ $trip->tracking_no }}">
                        <div class="flex flex-wrap items-start justify-between gap-s-3">
                            <dl class="grid flex-1 grid-cols-2 gap-s-4 md:grid-cols-4">
                                <x-account.fact :label="__('partners.trucks.driver')">{{ $trip->driver?->full_name }}</x-account.fact>
                                <x-account.fact :label="__('partners.trucks.plate')"><bdi dir="ltr">{{ $trip->plate }}</bdi></x-account.fact>
                                <x-account.fact :label="__('partners.trucks.load')">{{ $trip->product->localized('name')->text }} · {{ Weight::label($trip->planned_kg) }}</x-account.fact>
                                <x-account.fact :label="__('partners.trucks.to')">{{ $trip->order->merchant->name ?? $trip->destination->name }}</x-account.fact>
                            </dl>
                            <x-badge :variant="$variant" data-state="{{ $state }}">{{ __('partners.trucks.'.$state) }}</x-badge>
                        </div>
                        @if ($written && $written->problems->isNotEmpty())
                            <p class="text-xs text-ink-muted"><bdi dir="ltr" class="font-semibold">{{ $written->certificate_no }}</bdi> · {{ $written->problems->map(fn ($problem) => $problem->label())->implode(' ') }}</p>
                        @endif
                        @if ($open === $trip->tracking_no)
                            <form wire:submit="save" novalidate class="flex flex-col gap-s-4 border-t border-border pt-s-4" data-write>
                                <div class="grid gap-s-4 sm:grid-cols-2 lg:grid-cols-3">
                                    <x-input name="form.number" wire:model="form.number" :label="__('partners.trucks.number')" ltr required maxlength="60" autocomplete="off" />
                                    <x-input name="form.issued_on" wire:model="form.issued_on" type="date" :label="__('partners.trucks.issued_on')" ltr required />
                                    <x-input name="form.weight" wire:model="form.weight" :label="__('partners.trucks.weight')" :hint="__('partners.trucks.weight_hint')" ltr required inputmode="decimal" autocomplete="off" />
                                    <x-input name="form.volume" wire:model="form.volume" :label="__('partners.trucks.volume')" ltr optional inputmode="decimal" autocomplete="off" />
                                    <x-input name="form.seals" wire:model="form.seals" :label="__('partners.trucks.seals')" :hint="__('partners.trucks.seals_hint')" ltr optional autocomplete="off" />
                                    <x-input name="form.left_at" wire:model="form.left_at" :label="__('partners.trucks.left_at')" :hint="__('partners.trucks.left_hint')" ltr optional maxlength="5" autocomplete="off" />
                                </div>
                                <div class="flex flex-wrap gap-s-3">
                                    <x-button type="submit" wire:loading.attr="disabled" wire:target="save">{{ __('partners.trucks.save') }}</x-button>
                                    <x-button variant="ghost" wire:click="write('{{ $trip->tracking_no }}')">{{ __('partners.trucks.close') }}</x-button>
                                </div>
                            </form>
                        @else
                            <x-button variant="secondary" size="sm" class="self-start" wire:click="write('{{ $trip->tracking_no }}')" data-open>{{ __('partners.trucks.'.($written ? 'change' : 'write')) }}</x-button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    @if ($sites->isNotEmpty() && ($trucks->isNotEmpty() || $report))
        <section class="flex flex-col gap-s-5 rounded-lg border border-border bg-surface-alt p-s-5 md:p-s-6" data-sheet>
            <div class="flex flex-col gap-s-1">
                <h3 class="text-md font-semibold">{{ __('partners.trucks.sheet_title') }}</h3>
                <p class="max-w-text text-sm text-ink-muted">{{ __('partners.trucks.sheet_text') }}</p>
            </div>
            @if ($sites->count() > 1)
                <x-select name="site" wire:model="site" :label="__('partners.trucks.site')" :options="$sites->pluck('name', 'id')->all()" :placeholder="false" field-class="max-w-md" />
            @endif
            <x-button variant="ghost" class="self-start" icon="download" wire:click="download" wire:loading.attr="disabled" wire:target="download">{{ __('partners.trucks.download') }}</x-button>
            <form wire:submit="send" novalidate class="flex max-w-md flex-col gap-s-3">
                <x-input name="file" type="file" wire:model="file" :label="__('partners.trucks.file')" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="file:me-s-3 file:rounded-xs file:border-0 file:bg-navy-900 file:px-s-3 file:py-s-1 file:text-xs file:font-semibold file:text-sand-50" />
                <x-button type="submit" class="self-start" wire:loading.attr="disabled" wire:target="file, send">{{ __('partners.trucks.send') }}</x-button>
                <p wire:loading wire:target="file, send" class="text-xs text-ink-muted" role="status">{{ __('partners.trucks.sending') }}</p>
            </form>
            @if ($report)
                <div class="flex flex-col gap-s-2">
                    <h4 class="text-sm font-semibold">{{ __('certificates.sheet.report') }}: <bdi>{{ $report->file_name }}</bdi></h4>
                    <x-account.sheet-report :sheet="$report" />
                </div>
            @endif
        </section>
    @endif
</div>
