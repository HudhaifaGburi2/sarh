{{-- The papers a driver can photograph: a row each, and the licence's rows when we must ask. --}}
<ul class="flex flex-col gap-s-3">
    @foreach ($documents as $document)
        @php($name = $document->value)
        <li class="flex flex-col gap-s-4 rounded-md border border-border bg-surface p-s-4" data-document="{{ $name }}"
            @if ($document->isRequired()) x-show="me.editable" @elseif ($document === \App\Enums\DriverDocument::OwnerPermission) x-show="me.truck.ownership === 'other'" @endif>
            <div class="flex items-center gap-s-4">
                <div class="min-w-0 flex-1">
                    <p class="text-md font-semibold">{{ $document->getLabel() }}</p>
                    @if (in_array($document, [\App\Enums\DriverDocument::Passport, \App\Enums\DriverDocument::OwnerPermission], true))
                        <p class="text-sm text-ink-muted" x-show="!me.documents.{{ $name }}">{{ __("driver.hints.{$name}") }}</p>
                    @endif
                    <p x-show="me.documents.{{ $name }}" class="flex items-center gap-s-1 text-sm font-semibold text-success" data-received><x-icon name="circle-check" :size="18" />{{ __('driver.photos.received') }}</p>
                    @if ($document->isRead())
                        <p x-show="reading('{{ $name }}')?.status === 'queued'" class="text-sm text-ink-muted" role="status">{{ __('driver.paper.reading_short') }}</p>
                    @endif
                </div>
                <label x-show="me.can_add.includes('{{ $name }}')" class="relative inline-flex min-h-12 shrink-0 cursor-pointer items-center gap-s-2 rounded-sm bg-navy-900 px-s-4 text-md font-semibold text-sand-50 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus has-disabled:opacity-60">
                    <x-icon name="camera" :size="20" />
                    <span x-text="uploading === '{{ $name }}' ? @js(__('driver.photos.uploading')) : me.documents.{{ $name }} ? @js(__('driver.photos.again')) : @js(__('driver.photos.take'))"></span>
                    <input type="file" accept="image/*" class="sr-only" x-bind:disabled="busy" x-on:change="upload('{{ $name }}', $el)" aria-label="{{ $document->getLabel() }}">
                </label>
            </div>
            <p class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.{{ $name }}"></p>
            @if ($document === \App\Enums\DriverDocument::DrivingLicence)
                <template x-if="reading('{{ $name }}')?.status === 'check'">
                    <form x-on:submit.prevent="confirmPaper('{{ $name }}')" novalidate class="flex flex-col gap-s-5" data-check="{{ $name }}">
                        <p class="text-md font-semibold">{{ __('driver.paper.licence') }}</p>
                        @include('driver.partials.questions', ['paper' => $name])
                        <x-driver.button type="submit" data-confirm>{{ __('driver.save') }}</x-driver.button>
                    </form>
                </template>
            @endif
        </li>
    @endforeach
</ul>
