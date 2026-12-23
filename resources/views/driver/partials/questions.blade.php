{{-- The rows of a paper the driver must look at: what we read, already filled in, and why we ask. --}}
<template x-for="field in asked('{{ $paper }}')" x-bind:key="field.name">
    <div class="flex flex-col gap-s-2" x-bind:data-question="field.name">
        <label x-bind:for="'q-' + field.name" class="text-md font-semibold" x-text="labels[field.name]"></label>
        <template x-if="kind(field.name) === 'governorate'">
            <select x-bind:id="'q-' + field.name" x-model="answers['{{ $paper }}'][field.name]" class="control h-14 text-md" x-bind:aria-describedby="'q-' + field.name + '-error'" x-bind:aria-invalid="!!problem(field)">
                <option value="">{{ __('driver.choose') }}</option>
                @foreach ($governorates as $value => $text)
                    <option value="{{ $value }}">{{ $text }}</option>
                @endforeach
            </select>
        </template>
        <template x-if="kind(field.name) !== 'governorate'">
            <input x-bind:id="'q-' + field.name" x-bind:type="kind(field.name) === 'date' ? 'date' : 'text'" x-bind:inputmode="kind(field.name) === 'digits' ? 'numeric' : null"
                x-bind:dir="kind(field.name) === 'text' ? null : 'ltr'" x-bind:class="kind(field.name) === 'text' || 'rtl:text-right'" autocomplete="off"
                x-model="answers['{{ $paper }}'][field.name]" class="control h-14 text-md" x-bind:aria-describedby="'q-' + field.name + '-error'" x-bind:aria-invalid="!!problem(field)">
        </template>
        <p x-show="kind(field.name) === 'date' && field.value && !isDate(field.value)" class="text-sm text-ink-muted">{{ __('driver.paper.was') }} <bdi x-text="field.value"></bdi></p>
        <p x-bind:id="'q-' + field.name + '-error'" class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="problem(field)"></p>
    </div>
</template>
