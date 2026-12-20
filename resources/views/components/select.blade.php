{{--
    Native select inside x-field, with the chevron on the inline end.
    options: [value => label]. placeholder: a first, empty option (true for the default text).
--}}
@props(['name', 'options' => [], 'label' => null, 'hint' => null, 'error' => null, 'id' => null, 'required' => false, 'optional' => false, 'value' => null, 'placeholder' => true, 'fieldClass' => null])
@php
    $id ??= 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $error ??= isset($errors) ? $errors->first($name) : null;
    $describedBy = trim(($hint ? "{$id}-hint " : '')."{$id}-error");
    $selected = (string) old($name, $value);
@endphp
<x-field :id="$id" :label="$label" :hint="$hint" :error="$error" :required="$required" :optional="$optional" :class="$fieldClass">
    <div class="relative">
        <select
            id="{{ $id }}"
            name="{{ $name }}"
            @required($required)
            aria-describedby="{{ $describedBy }}"
            @if ($error) aria-invalid="true" @endif
            {{ $attributes->class('control') }}
        >
            @if ($placeholder)
                <option value="" @selected($selected === '')>{{ $placeholder === true ? __('ui.select_placeholder') : $placeholder }}</option>
            @endif
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected($selected === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
            {{ $slot }}
        </select>
        <x-icon name="chevron-down" :size="18" class="pointer-events-none absolute end-s-4 top-1/2 -translate-y-1/2 text-ink-muted" />
    </div>
</x-field>
