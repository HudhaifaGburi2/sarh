{{--
    Phone or WhatsApp number: a flag and dial code that open a list to search in, beside the number. The one phone field
    of the website (ADR 0025): change it here and every form follows. Behaviour in resources/js/phone.js.
    wire:model gives one international number ("+9647700000000"). country: a Livewire property that keeps the country
    (alpha-3) by itself; then wire:model gives the number as typed. start: the country at first, when there is no such property.
    Fires country-picked with the alpha-3 code. Extra attributes land on the field.
--}}
@props(['name', 'label' => null, 'hint' => null, 'error' => null, 'id' => null, 'required' => false, 'optional' => false, 'value' => null, 'fieldClass' => null, 'country' => null, 'start' => 'IRQ'])
@php
    $id ??= 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $error ??= isset($errors) ? $errors->first($name) : null;
    $hint ??= __('ui.phone_hint');
    $model = $attributes->whereStartsWith('wire:model')->first();
    $settings = ['number' => $model, 'country' => $country, 'start' => $start, 'first' => \App\Support\DialCodes::FIRST, 'flags' => asset('images/flags')];
@endphp
<x-field :id="$id" :label="$label" :hint="$hint" :error="$error" :required="$required" :optional="$optional" :class="$fieldClass"
    x-data="phoneField({{ \Illuminate\Support\Js::from($settings) }})" :attributes="$attributes->whereDoesntStartWith('wire:model')">
    <div class="control flex items-stretch overflow-hidden px-0" dir="ltr">
        <div wire:ignore class="flex shrink-0">
            <button type="button" x-on:click="open()" id="{{ $id }}Country" data-phone-country aria-haspopup="dialog"
                x-bind:aria-label="chosen ? `{{ __('ui.country_code') }}: ${chosen.name} ${chosen.code}` : @js(__('ui.country_choose'))"
                class="flex min-w-11 cursor-pointer items-center gap-s-2 border-e border-border ps-s-3 pe-s-2 font-semibold hover:bg-surface-alt focus-visible:-outline-offset-3">
                <img x-cloak x-show="chosen" x-bind:src="flag(chosen)" alt="" width="24" height="18" class="h-4.5 w-6 rounded-[2px] shadow-1">
                <span x-show="!chosen"><x-icon name="globe" :size="20" class="text-ink-muted" /></span>
                <span x-text="chosen?.code ?? '+'">+</span>
                <x-icon name="chevron-down" :size="16" class="text-ink-muted" />
            </button>

            <dialog x-ref="list" class="ui-dialog country-list" aria-labelledby="{{ $id }}-countries" dir="{{ LaravelLocalization::getCurrentLocaleDirection() }}"
                x-on:click="$event.target === $el && close()" x-on:close.stop data-country-list>
                <div class="flex h-full flex-col overflow-hidden bg-surface text-ink shadow-3 tablet:rounded-lg">
                    <header class="flex flex-col gap-s-2 border-b border-border px-s-5 pt-s-3 pb-s-4">
                        <div class="flex items-center justify-between">
                            <h2 id="{{ $id }}-countries" class="heading heading-sub text-h5">{{ __('ui.country_choose') }}</h2>
                            <button type="button" x-on:click="close()" class="-me-s-3 inline-flex size-11 items-center justify-center rounded-sm text-ink-muted hover:bg-surface-alt hover:text-ink" data-country-close>
                                <x-icon name="x" /><span class="sr-only">{{ __('ui.close') }}</span>
                            </button>
                        </div>
                        <div class="control flex items-center gap-s-2">
                            <x-icon name="search" :size="18" class="shrink-0 text-ink-muted" />
                            <input x-ref="search" x-model="search" x-on:input="active = 0; $refs.options.scrollTop = 0" type="text" class="control-bare" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="done"
                                role="combobox" aria-expanded="true" aria-autocomplete="list" aria-controls="{{ $id }}-options" x-bind:aria-activedescendant="found[active] ? `{{ $id }}-option-${active}` : null"
                                aria-label="{{ __('ui.country_search') }}" placeholder="{{ __('ui.country_search') }}" data-country-search
                                x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)" x-on:keydown.enter.prevent="pick(found[active])">
                        </div>
                    </header>
                    <ul x-ref="options" id="{{ $id }}-options" role="listbox" tabindex="-1" aria-label="{{ __('ui.country_choose') }}" class="min-h-0 flex-1 overflow-y-auto overscroll-contain pb-s-4 outline-none"
                        x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)" x-on:keydown.enter.prevent="pick(found[active])">
                        <template x-for="(option, index) in found" :key="(option.group ?? 'found') + option.id">
                            <li role="presentation">
                                <p x-show="option.group && option.group !== found[index - 1]?.group" x-text="option.group === 'first' ? @js(__('ui.country_first')) : @js(__('ui.country_all'))"
                                    class="px-s-5 pt-s-4 pb-s-1 text-xs font-semibold text-ink-muted"></p>
                                <div role="option" x-bind:id="`{{ $id }}-option-${index}`" x-bind:aria-selected="option.id === country" x-bind:data-country="option.id" x-bind:data-active="index === active || null"
                                    x-on:click="pick(option)" class="flex min-h-12 cursor-pointer items-center gap-s-3 px-s-5 hover:bg-surface-alt data-active:bg-surface-alt aria-selected:font-semibold">
                                    <img x-bind:src="flag(option)" alt="" width="24" height="18" loading="lazy" decoding="async" class="h-4.5 w-6 shrink-0 rounded-[2px] shadow-1">
                                    <span x-text="option.name" class="min-w-0 flex-1"></span>
                                    <span x-show="option.id === country"><x-icon name="check" :size="18" class="text-teal-600" /></span>
                                    <bdi x-text="option.code" dir="ltr" class="shrink-0 text-ink-muted"></bdi>
                                </div>
                            </li>
                        </template>
                        <li x-show="found.length === 0" role="presentation" class="p-s-5 text-sm text-ink-muted" data-country-none>{{ __('ui.country_none') }}</li>
                    </ul>
                </div>
            </dialog>
            <script type="application/json" data-dial-codes>{!! json_encode(\App\Support\DialCodes::options(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        </div>
        <input
            id="{{ $id }}"
            x-ref="number"
            type="tel"
            inputmode="tel"
            autocomplete="tel"
            x-bind:placeholder="country === 'IRQ' ? '0770 000 0000' : ''"
            x-on:input="typed($event)"
            x-on:change="typed($event)"
            @if ($country) name="{{ $name }}" {{ $attributes->whereStartsWith('wire:model') }} @endif
            @required($required)
            aria-describedby="{{ $id }}-hint {{ $id }}-error"
            @if ($error) aria-invalid="true" @endif
            class="control-bare px-s-3"
        >
        @if (! $country && ! $model)
            <input type="hidden" name="{{ $name }}" x-ref="value" value="{{ old($name, $value) }}">
        @endif
    </div>
</x-field>
