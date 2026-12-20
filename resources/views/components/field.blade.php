{{--
    Label, control, hint and error for one form field (spec: x-field). x-input, x-select,
    x-textarea, x-phone-input and x-number-unit render it for you; use it directly for
    custom controls. The error line is an aria-live region so screen readers hear it.
--}}
@props(['id', 'label' => null, 'hint' => null, 'error' => null, 'required' => false, 'optional' => false])
<div {{ $attributes->class('flex flex-col gap-s-2') }}>
    @if ($label)
        <label for="{{ $id }}" class="text-sm font-semibold">
            {{ $label }}@if ($required)<span class="ms-1 text-danger" aria-hidden="true">*</span>@elseif ($optional)<span class="ms-1 font-normal text-ink-muted">({{ __('ui.optional') }})</span>@endif
        </label>
    @endif
    {{ $slot }}
    @if ($hint)
        <p id="{{ $id }}-hint" class="text-xs text-ink-muted">{{ $hint }}</p>
    @endif
    <p id="{{ $id }}-error" class="flex items-center gap-s-1 text-xs font-medium text-danger empty:hidden" aria-live="polite">@if ($error)<x-icon name="circle-alert" :size="16" class="shrink-0" /><span>{{ $error }}</span>@endif</p>
</div>
