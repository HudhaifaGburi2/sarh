{{--
    Selectable tiles (packing options, Incoterms…). One choice by default; multiple: true
    makes them checkboxes. options: [value => ['label' => …, 'hint' => …, 'icon' => …]] or
    [value => 'label']. Extra attributes (wire:model) land on every input.
--}}
@props(['name', 'options' => [], 'legend' => null, 'value' => null, 'multiple' => false, 'error' => null, 'required' => false, 'columns' => 3])
@php
    $error ??= isset($errors) ? $errors->first($name) : null;
    $selected = array_map('strval', (array) old($name, $value));
    $id = 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $cols = ['2' => 'sm:grid-cols-2', '3' => 'sm:grid-cols-2 lg:grid-cols-3', '4' => 'sm:grid-cols-2 lg:grid-cols-4'][(string) $columns] ?? 'sm:grid-cols-3';
@endphp
<fieldset class="flex flex-col gap-s-2" aria-describedby="{{ $id }}-error" @if ($error) aria-invalid="true" @endif>
    @if ($legend)
        <legend class="mb-s-2 text-sm font-semibold">{{ $legend }}@if ($required)<span class="ms-1 text-danger" aria-hidden="true">*</span>@endif</legend>
    @endif
    <div class="grid grid-cols-1 gap-s-3 {{ $cols }}">
        @foreach ($options as $optionValue => $option)
            @php $option = is_array($option) ? $option : ['label' => $option]; @endphp
            <label @class([
                'relative flex min-h-11 cursor-pointer items-start gap-s-3 rounded-sm border-[1.5px] border-border bg-surface p-s-4',
                'transition-[border-color,background-color,box-shadow] duration-(--dur-2) ease-std hover:border-navy-300',
                'has-checked:border-teal-600 has-checked:bg-teal-100/50 in-[.theme-dark]:has-checked:border-teal-300 in-[.theme-dark]:has-checked:bg-teal-700/30',
                'has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus',
                'has-disabled:cursor-not-allowed has-disabled:opacity-60',
                'border-danger' => $error,
            ])>
                <input
                    type="{{ $multiple ? 'checkbox' : 'radio' }}"
                    name="{{ $multiple ? $name.'[]' : $name }}"
                    value="{{ $optionValue }}"
                    @checked(in_array((string) $optionValue, $selected, true))
                    @if (! $multiple) @required($required) @endif
                    {{ $attributes->class('peer sr-only') }}
                >
                @if (! empty($option['icon']))
                    <x-icon :name="$option['icon']" :size="24" class="mt-0.5 shrink-0 text-teal-600 in-[.theme-dark]:text-teal-300" />
                @endif
                <span class="flex flex-1 flex-col gap-0.5">
                    <span class="text-sm font-semibold">{{ $option['label'] }}</span>
                    @if (! empty($option['hint']))
                        <span class="text-xs text-ink-muted">{{ $option['hint'] }}</span>
                    @endif
                </span>
                <x-icon name="circle-check" :size="20" class="shrink-0 text-teal-600 opacity-0 transition-opacity duration-(--dur-2) peer-checked:opacity-100 in-[.theme-dark]:text-teal-300" />
            </label>
        @endforeach
    </div>
    <p id="{{ $id }}-error" class="flex items-center gap-s-1 text-xs font-medium text-danger empty:hidden" aria-live="polite">@if ($error)<x-icon name="circle-alert" :size="16" class="shrink-0" /><span>{{ $error }}</span>@endif</p>
</fieldset>
