{{--
    Phone or WhatsApp number in international form (E.164), always LTR. Server-side
    validation uses propaganistas/laravel-phone (step 5), which also adds a country picker
    to the quote sheet. Extra attributes land on the <input>.
--}}
@props(['name', 'label' => null, 'hint' => null, 'error' => null, 'id' => null, 'required' => false, 'optional' => false, 'value' => null, 'fieldClass' => null])
@php
    $id ??= 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $error ??= isset($errors) ? $errors->first($name) : null;
    $hint ??= __('ui.phone_hint');
    $describedBy = "{$id}-hint {$id}-error";
@endphp
<x-field :id="$id" :label="$label" :hint="$hint" :error="$error" :required="$required" :optional="$optional" :class="$fieldClass">
    <div class="control flex items-center gap-s-2" dir="ltr">
        <x-icon name="phone" :size="18" class="shrink-0 text-ink-muted" />
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="tel"
            inputmode="tel"
            autocomplete="tel"
            placeholder="+964 770 000 0000"
            @if (! $attributes->whereStartsWith('wire:model')->getAttributes()) value="{{ old($name, $value) }}" @endif
            @required($required)
            aria-describedby="{{ $describedBy }}"
            @if ($error) aria-invalid="true" @endif
            {{ $attributes->class('control-bare') }}
        >
    </div>
</x-field>
