{{--
    One field of the driver app, bound to form.{name}; its error is errors.{name}, from the
    API. masked: a number we already hold, shown by its last digits, that may stay empty.
--}}
@props(['name', 'label', 'hint' => null, 'type' => 'text', 'optional' => false, 'masked' => false, 'ltr' => false, 'options' => null, 'model' => null])
@php
    $id = 'd-'.str_replace('_', '-', $name);
    $model ??= "form.{$name}";
    $ltr = $ltr || $type === 'date';
@endphp
<div {{ $attributes->only('class')->class('flex flex-col gap-s-2') }}>
    <label for="{{ $id }}" class="text-md font-semibold">{{ $label }}@if ($optional)<span class="ms-1 text-sm font-normal text-ink-muted">({{ __('driver.optional') }})</span>@endif</label>
    @if ($options !== null)
        <div class="relative">
            <select id="{{ $id }}" x-model="{{ $model }}" x-on:input="delete errors.{{ $name }}" class="control h-14 text-md" aria-describedby="{{ $id }}-error" x-bind:aria-invalid="!!errors.{{ $name }}">
                <option value="">{{ __('driver.choose') }}</option>
                @foreach ($options as $value => $text)
                    <option value="{{ $value }}">{{ $text }}</option>
                @endforeach
                {{ $slot }}
            </select>
            <x-icon name="chevron-down" :size="20" class="pointer-events-none absolute end-s-4 top-1/2 -translate-y-1/2 text-ink-muted" />
        </div>
    @else
        <input id="{{ $id }}" type="{{ $type }}" x-model="{{ $model }}" x-on:input="delete errors.{{ $name }}" @if ($ltr) dir="ltr" @endif
            aria-describedby="{{ $id }}-hint {{ $id }}-error" x-bind:aria-invalid="!!errors.{{ $name }}"
            {{ $attributes->except('class')->class(['control h-14 text-md', 'rtl:text-right' => $ltr]) }}>
    @endif
    <p id="{{ $id }}-hint" class="text-sm text-ink-muted empty:hidden">@if ($masked)<span x-show="me?.masked?.{{ $name }}" x-text="@js(__('driver.saved_number')).replace(':value', '\u2066' + me?.masked?.{{ $name }} + '\u2069')"></span>@if ($hint)<span x-show="!me?.masked?.{{ $name }}">{{ $hint }}</span>@endif @elseif ($hint){{ $hint }}@endif</p>
    <p id="{{ $id }}-error" class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.{{ $name }}"></p>
</div>
