@use('App\Customs\Declaration')
@php($trip = $customs->shipment)
<div class="flex flex-col gap-s-6" data-account-page="clearance">
    <a href="{{ route('account.page', [$company, 'clearances']) }}" wire:navigate class="link inline-flex min-h-11 items-center gap-s-2 self-start text-sm font-semibold">
        <x-icon name="arrow-right" :size="18" class="ltr:rotate-180" />{{ __('customs.broker.back') }}
    </a>
    <div class="flex flex-col gap-s-2">
        <div class="flex flex-wrap items-center gap-s-3">
            <h2 class="heading heading-sub text-h4"><bdi dir="ltr">{{ $trip->plate ?? $trip->tracking_no }}</bdi> · {{ $customs->border->name }}</h2>
            <x-account.customs-status :status="$customs->status" data-customs-status="{{ $customs->status->value }}" />
        </div>
        <p class="text-sm text-ink-muted">{{ $customs->direction->getLabel() }} · {{ __('customs.broker.truck_is', ['status' => $trip->status->label()]) }}</p>
        @if ($customs->remark)<x-account.alert class="max-w-text" data-remark>{{ $customs->remark }}</x-account.alert>@endif
    </div>

    @if ($steps !== [])
        <section class="flex flex-col gap-s-5 rounded-lg border-2 border-accent bg-surface p-s-5 md:p-s-6" data-steps>
            <h3 class="text-lg font-semibold">{{ __('customs.broker.what_now') }}</h3>
            <div class="flex flex-wrap gap-s-3">
                @foreach ($steps as $name)
                    <x-button :variant="$step === $name || ($step === null && $loop->first) ? 'primary' : 'ghost'" wire:click="choose('{{ $name }}')" aria-expanded="{{ $step === $name ? 'true' : 'false' }}" aria-controls="customs-step" data-step="{{ $name }}">{{ __("customs.broker.steps.{$name}") }}</x-button>
                @endforeach
            </div>
            @if ($step)
                <form wire:submit="save" wire:key="step-{{ $step }}" novalidate id="customs-step" class="flex max-w-md flex-col gap-s-4" data-form="{{ $step }}">
                    @if (in_array($step, ['submit', 'clear'], true))
                        <x-input name="declarationNo" wire:model="declarationNo" :label="__('customs.fields.declaration_no')" ltr maxlength="60" autocomplete="off" />
                    @endif
                    @if ($step === 'clear')
                        <x-input name="fee" wire:model="fee" :label="__('customs.fields.fee_usd')" :hint="__('customs.broker.fee_hint')" ltr inputmode="decimal" optional autocomplete="off" />
                    @endif
                    @if (in_array($step, ['ask', 'reject'], true))
                        <x-textarea name="text" wire:model="text" :label="__('customs.fields.'.($step === 'ask' ? 'question' : 'reason'))" rows="3" maxlength="400" />
                    @endif
                    <x-button type="submit" size="lg" class="self-start" wire:loading.attr="disabled" wire:target="save" data-save>{{ __("customs.broker.save.{$step}") }}</x-button>
                </form>
            @endif
        </section>
    @endif

    <div class="grid gap-s-6 lg:grid-cols-2">
        <section class="flex flex-col gap-s-4 rounded-lg border border-border bg-surface p-s-5 md:p-s-6">
            <div class="flex flex-wrap items-center justify-between gap-s-3">
                <h3 class="text-md font-semibold">{{ __('customs.fields.papers') }} <bdi dir="ltr" class="font-normal text-ink-muted" data-count>{{ $pack->count() }}</bdi></h3>
                <x-button variant="ghost" size="sm" icon="download" :href="route('account.customs-pack', [$company, $customs->id])" data-pack>{{ __('customs.broker.download') }}</x-button>
            </div>
            <ul class="flex flex-col divide-y divide-border">
                @foreach ($pack->items as $item)
                    <li class="flex min-h-14 flex-wrap items-center justify-between gap-x-s-4 gap-y-s-2 py-s-3" wire:key="item-{{ $item->key() }}" data-item="{{ $item->key() }}" data-there="{{ $item->isThere() ? 'yes' : 'no' }}">
                        <span class="flex min-w-0 flex-col gap-0.5">
                            <span class="text-sm font-semibold">{{ $item->kind->label() }}</span>
                            @if ($item->number)<bdi dir="ltr" class="self-start text-xs text-ink-muted">{{ $item->number }}</bdi>@endif
                        </span>
                        <span class="flex flex-wrap items-center gap-s-4">
                            @forelse ($item->files as $file)
                                <a href="{{ route('account.customs-paper', [$company, $customs->id, $item->key(), $loop->count > 1 ? $loop->iteration : null]) }}" target="_blank" rel="noopener" class="link inline-flex min-h-11 items-center gap-s-2 text-sm font-semibold"><x-icon name="image" :size="18" />{{ __('customs.pack.open') }}@if ($loop->count > 1) {{ $loop->iteration }}@endif</a>
                            @empty
                                <x-badge :variant="$item->isThere() ? 'success' : ($item->isMissing() ? 'warning' : 'neutral')">{{ __('customs.'.($item->isThere() ? 'pack.known' : 'sheet.missing')) }}</x-badge>
                            @endforelse
                            @if ($item->paper && $item->paper->source === $own && $item->paper->customs_clearance_id)
                                <span x-data="{ sure: false }" class="inline-flex items-center gap-s-4 text-sm">
                                    <button type="button" x-show="!sure" x-on:click="sure = true" class="link min-h-11" data-remove>{{ __('customs.actions.remove') }}</button>
                                    <button type="button" x-show="sure" x-cloak wire:click="remove({{ $item->paper->id }})" class="min-h-11 font-semibold text-danger underline" data-yes>{{ __('customs.broker.remove_yes') }}</button>
                                    <button type="button" x-show="sure" x-cloak x-on:click="sure = false" class="link min-h-11">{{ __('partners.loads.no') }}</button>
                                </span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
            @if ($customs->status->isOpen())<p class="text-xs text-ink-muted">{{ __('customs.broker.private') }}</p>@endif
            <details wire:ignore.self class="group rounded-md bg-surface-alt px-s-4" data-add>
                <summary class="flex min-h-12 cursor-pointer items-center justify-between gap-s-3 text-sm font-semibold">{{ __('customs.broker.add') }}<x-icon name="chevron-down" :size="18" class="transition-transform group-open:rotate-180" /></summary>
                <form wire:submit="add" novalidate class="flex flex-col gap-s-3 pb-s-4">
                    <x-select name="kind" wire:model="kind" :label="__('customs.fields.kind')" :options="$kinds" :placeholder="false" />
                    <x-input name="number" wire:model="number" :label="__('customs.fields.number')" ltr optional maxlength="80" autocomplete="off" />
                    <x-input name="file" type="file" wire:model="file" :label="__('customs.fields.file')" :hint="__('customs.hints.file')" accept="application/pdf,image/*" class="file:me-s-3 file:rounded-xs file:border-0 file:bg-navy-900 file:px-s-3 file:py-s-1 file:text-xs file:font-semibold file:text-sand-50" />
                    <x-button type="submit" class="self-start" wire:loading.attr="disabled" wire:target="file, add" data-add-save>{{ __('customs.actions.add') }}</x-button>
                    <p wire:loading wire:target="file, add" class="text-xs text-ink-muted" role="status">{{ __('partners.trucks.sending') }}</p>
                </form>
            </details>
        </section>

        <section class="flex flex-col gap-s-4 self-start rounded-lg border border-border bg-surface p-s-5 md:p-s-6" data-facts>
            <h3 class="text-md font-semibold">{{ __('customs.sections.declare') }}</h3>
            <dl class="grid grid-cols-2 gap-s-4">
                @foreach ($facts as $field => $value)
                    <x-account.fact :label="__('customs.declare.'.$field)" data-fact="{{ $field }}">
                        @if (blank($value)) — @elseif (in_array($field, Declaration::LATIN, true))<bdi dir="ltr">{{ Declaration::text($value) }}</bdi>@else{{ Declaration::text($value) }}@endif
                    </x-account.fact>
                @endforeach
            </dl>
        </section>
    </div>

    <x-button variant="whatsapp" :href="\App\Support\WhatsApp::link(__('customs.broker.help_message', ['tracking' => $trip->tracking_no]))" class="self-start">{{ __('customs.broker.help') }}</x-button>
</div>
