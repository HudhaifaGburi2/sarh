{{-- One checkbox with its label; the whole row is the 44px touch target. --}}
@props(['name', 'label', 'id' => null, 'value' => '1', 'checked' => false, 'hint' => null, 'error' => null, 'required' => false])
@php
    $id ??= 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $error ??= isset($errors) ? $errors->first($name) : null;
@endphp
<div class="flex flex-col gap-s-1">
    <label for="{{ $id }}" class="flex min-h-11 cursor-pointer items-start gap-s-3 py-s-2 has-disabled:cursor-not-allowed has-disabled:text-ink-muted">
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="checkbox"
            value="{{ $value }}"
            @checked(old($name, $checked))
            @required($required)
            aria-describedby="{{ $id }}-error"
            @if ($error) aria-invalid="true" @endif
            {{ $attributes->class('mt-1 size-5 shrink-0 cursor-pointer accent-teal-600 disabled:cursor-not-allowed in-[.theme-dark]:accent-teal-300') }}
        >
        <span class="text-sm">
            {{ $label }}@if ($required)<span class="ms-1 text-danger" aria-hidden="true">*</span>@endif
            @if ($hint)
                <span class="block text-xs text-ink-muted">{{ $hint }}</span>
            @endif
        </span>
    </label>
    <p id="{{ $id }}-error" class="flex items-center gap-s-1 text-xs font-medium text-danger empty:hidden" aria-live="polite">@if ($error)<x-icon name="circle-alert" :size="16" class="shrink-0" /><span>{{ $error }}</span>@endif</p>
</div>
