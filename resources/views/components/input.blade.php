{{--
    Text input inside x-field. Every attribute not listed in @props (wire:model, autocomplete,
    inputmode, placeholder…) lands on the <input>. The error comes from the validation bag
    by `name` unless `error` is passed.
--}}
@props(['name', 'label' => null, 'hint' => null, 'error' => null, 'id' => null, 'type' => 'text', 'required' => false, 'optional' => false, 'value' => null, 'ltr' => false, 'fieldClass' => null])
@php
    $id ??= 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $error ??= isset($errors) ? $errors->first($name) : null;
    $describedBy = trim(($hint ? "{$id}-hint " : '')."{$id}-error");
@endphp
<x-field :id="$id" :label="$label" :hint="$hint" :error="$error" :required="$required" :optional="$optional" :class="$fieldClass">
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @if (! $attributes->whereStartsWith('wire:model')->getAttributes()) value="{{ old($name, $value) }}" @endif
        @required($required)
        aria-describedby="{{ $describedBy }}"
        @if ($error) aria-invalid="true" @endif
        @if ($ltr) dir="ltr" @endif
        {{ $attributes->class(['control', 'rtl:text-right' => $ltr]) }}
    >
</x-field>
