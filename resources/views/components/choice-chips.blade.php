{{--
    One choice from a few short ones (multiple: any of them), as chips: a grade's name or a form, with a small note below it.
    options: [value => ['label' => LocalizedText|string, 'note' => ?string, 'icon' => ?string]].
    Real radio buttons or checkboxes, so a form works with them without JavaScript. Extra attributes land on every input.
--}}
@props(['name', 'options', 'legend', 'id', 'error' => null, 'required' => false, 'value' => null, 'multiple' => false])
<fieldset class="flex flex-col" aria-describedby="{{ $id }}-error" @if ($error) aria-invalid="true" @endif>
    <legend class="mb-s-2 text-sm font-semibold">{{ $legend }}@if ($required)<span class="ms-1 text-danger" aria-hidden="true">*</span>@endif</legend>
    <div class="flex flex-wrap gap-s-2">
        @foreach ($options as $key => $option)
            <label class="relative flex min-h-11 cursor-pointer items-center gap-s-2 rounded-sm border-[1.5px] border-border bg-surface px-s-3 py-s-1 transition-[border-color,background-color] duration-(--dur-2) ease-std hover:border-navy-300 has-checked:border-teal-600 has-checked:bg-teal-100/60 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus">
                <input type="{{ $multiple ? 'checkbox' : 'radio' }}" name="{{ $multiple ? $name.'[]' : $name }}" value="{{ $key }}" @checked((string) $value === (string) $key) {{ $attributes->class('absolute inset-0 cursor-pointer opacity-0') }}>
                @if ($option['icon'] ?? null)
                    <x-icon :name="$option['icon']" :size="18" class="shrink-0 text-teal-600" />
                @endif
                <span class="flex flex-col">
                    @if ($option['label'] instanceof \App\Support\LocalizedText)
                        <span class="text-sm leading-snug font-semibold" {{ new \Illuminate\View\ComponentAttributeBag($option['label']->attributes()) }}><bdi>{{ $option['label']->text }}</bdi></span>
                    @else
                        <span class="text-sm leading-snug font-semibold"><bdi>{{ $option['label'] }}</bdi></span>
                    @endif
                    @if ($option['note'] ?? null)
                        <span class="text-xs text-ink-muted"><bdi>{{ $option['note'] }}</bdi></span>
                    @endif
                </span>
            </label>
        @endforeach
    </div>
    <p id="{{ $id }}-error" class="mt-s-1 flex items-center gap-s-1 text-xs font-medium text-danger empty:hidden" aria-live="polite">@if ($error)<x-icon name="circle-alert" :size="16" class="shrink-0" /><span>{{ $error }}</span>@endif</p>
</fieldset>
