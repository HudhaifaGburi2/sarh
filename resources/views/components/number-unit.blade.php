{{--
    A number with its unit (quantity in MT by default). Pass several units to get a unit
    select: units: ['mt' => 'MT', 'drums' => 'drums'] with unitName for its field name.
    A text field on purpose: type="number" swallows Arabic digits and thousands separators
    without a word. The form reads them with App\Support\Digits.
--}}
@props(['name', 'label' => null, 'hint' => null, 'error' => null, 'id' => null, 'required' => false, 'optional' => false, 'value' => null, 'units' => null, 'unitName' => null, 'unit' => 'mt', 'fieldClass' => null])
@php
    $id ??= 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $error ??= isset($errors) ? $errors->first($name) : null;
    $describedBy = trim(($hint ? "{$id}-hint " : '')."{$id}-error");
    $units ??= [$unit => __('ui.units.'.$unit)];
    $unitName ??= $name.'_unit';
    $selectedUnit = (string) old($unitName, $unit);
@endphp
<x-field :id="$id" :label="$label" :hint="$hint" :error="$error" :required="$required" :optional="$optional" :class="$fieldClass">
    <div class="control flex items-center gap-s-3 pe-0">
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="text"
            inputmode="decimal"
            autocomplete="off"
            dir="ltr"
            @if (! $attributes->whereStartsWith('wire:model')->getAttributes()) value="{{ old($name, $value) }}" @endif
            @required($required)
            aria-describedby="{{ $describedBy }}"
            @if ($error) aria-invalid="true" @endif
            {{ $attributes->class('control-bare rtl:text-right') }}
        >
        @if (count($units) > 1)
            <label for="{{ $id }}-unit" class="sr-only">{{ $label }}</label>
            <select id="{{ $id }}-unit" name="{{ $unitName }}" class="h-full min-h-11 cursor-pointer appearance-none border-s-[1.5px] border-border bg-surface-alt px-s-4 text-sm font-semibold">
                @foreach ($units as $unitValue => $unitLabel)
                    <option value="{{ $unitValue }}" @selected($selectedUnit === (string) $unitValue)>{{ $unitLabel }}</option>
                @endforeach
            </select>
        @else
            <span class="flex h-full min-h-11 items-center border-s-[1.5px] border-border bg-surface-alt px-s-4 text-sm font-semibold text-ink-muted">{{ reset($units) }}</span>
            <input type="hidden" name="{{ $unitName }}" value="{{ array_key_first($units) }}">
        @endif
    </div>
</x-field>
