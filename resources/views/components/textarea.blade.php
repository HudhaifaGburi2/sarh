{{-- Multi-line text inside x-field. Extra attributes land on the <textarea>. --}}
@props(['name', 'label' => null, 'hint' => null, 'error' => null, 'id' => null, 'required' => false, 'optional' => false, 'rows' => 4, 'fieldClass' => null])
@php
    $id ??= 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $error ??= isset($errors) ? $errors->first($name) : null;
    $describedBy = trim(($hint ? "{$id}-hint " : '')."{$id}-error");
@endphp
<x-field :id="$id" :label="$label" :hint="$hint" :error="$error" :required="$required" :optional="$optional" :class="$fieldClass">
    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @required($required)
        aria-describedby="{{ $describedBy }}"
        @if ($error) aria-invalid="true" @endif
        {{ $attributes->class('control') }}
    >{{ $slot->isEmpty() ? old($name) : $slot }}</textarea>
</x-field>
