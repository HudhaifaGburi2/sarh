{{-- The paper form: photograph it, wait, then check what was read. Typing is only for a photo we cannot read. --}}
@php($form = \App\Enums\DriverDocument::DriverForm->value)
<section data-view="paper" class="flex flex-col gap-s-6" x-bind:data-reading="reading('{{ $form }}')?.status ?? 'none'">
    <template x-if="reading('{{ $form }}')?.by_hand">
        <div class="flex flex-col gap-s-6" data-by-hand>
            <x-icon name="circle-check" :size="64" class="self-center text-teal-600" />
            <div role="status" class="flex flex-col gap-s-3">
                <h1 tabindex="-1" class="heading text-h2 outline-none">{{ __('driver.paper.kept') }}</h1>
                <p class="text-lg text-ink-muted">{{ __('driver.paper.kept_text') }}</p>
            </div>
            <x-driver.button x-on:click="openStep('personal')" data-type>{{ __('driver.paper.type') }}</x-driver.button>
        </div>
    </template>

    <template x-if="!['queued', 'check'].includes(reading('{{ $form }}')?.status) && !reading('{{ $form }}')?.by_hand">
        <div class="flex flex-col gap-s-6">
            <template x-if="reading('{{ $form }}')?.status === 'failed'">
                <div role="alert" class="rounded-md bg-amber-100 p-s-5 text-navy-900" data-failed>
                    <p class="text-lg font-semibold" x-text="reading('{{ $form }}').wrong_paper ? @js(__('driver.paper.wrong')) : @js(__('driver.paper.failed'))"></p>
                    <p class="text-md">{{ __('driver.paper.failed_text') }}</p>
                </div>
            </template>
            <div class="flex flex-col gap-s-3">
                <h1 tabindex="-1" class="heading text-h2 outline-none">{{ __('driver.paper.title') }}</h1>
                <p class="text-lg text-ink-muted">{{ __('driver.paper.text') }}</p>
            </div>
            @include('driver.partials.country')
            <x-icon name="file-text" :size="96" class="self-center text-teal-600" />
            <label class="relative flex min-h-18 w-full cursor-pointer items-center justify-center gap-s-3 rounded-sm bg-accent px-s-5 text-lg font-semibold text-navy-900 active:bg-accent-hover has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus has-disabled:opacity-60" data-take-form>
                <x-icon name="camera" :size="28" />
                <span x-text="uploading ? @js(__('driver.photos.uploading')) : @js(__('driver.paper.take'))"></span>
                <input type="file" accept="image/*" class="sr-only" x-bind:disabled="busy" x-on:change="upload('{{ $form }}', $el)">
            </label>
            <p class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.{{ $form }} ?? errors.consent"></p>
            <p class="text-sm text-ink-muted">{{ __('driver.paper.consent') }}</p>
            <x-driver.button variant="ghost" x-show="reading('{{ $form }}')?.status === 'failed'" x-on:click="openStep('personal')" data-type>{{ __('driver.paper.type') }}</x-driver.button>
        </div>
    </template>

    <template x-if="reading('{{ $form }}')?.status === 'queued'">
        <div role="status" class="flex flex-col items-center gap-s-4 py-s-9 text-center">
            <x-icon name="loader-circle" :size="48" class="animate-spin text-teal-600 motion-reduce:animate-none" />
            <h1 tabindex="-1" class="heading text-h3 outline-none">{{ __('driver.paper.reading') }}</h1>
            <p class="text-lg text-ink-muted">{{ __('driver.paper.reading_text') }}</p>
        </div>
    </template>

    <template x-if="reading('{{ $form }}')?.status === 'check'">
        <form x-on:submit.prevent="confirmPaper('{{ $form }}')" novalidate class="flex flex-col gap-s-6" data-check="{{ $form }}">
            <h1 tabindex="-1" class="heading text-h2 outline-none">{{ __('driver.paper.check') }}</h1>
            <div x-show="asked('{{ $form }}').length" class="flex flex-col gap-s-5 rounded-md border-2 border-warning bg-surface p-s-5" data-fix>
                <h2 class="text-lg font-semibold">{{ __('driver.paper.fix') }}</h2>
                @include('driver.partials.questions', ['paper' => $form])
            </div>
            <div class="flex flex-col gap-s-3">
                <h2 class="text-lg font-semibold">{{ __('driver.paper.read') }}</h2>
                @foreach (['main', 'rest'] as $group)
                    @if ($group === 'rest')
                        <details class="group rounded-md border border-border bg-surface px-s-4" x-show="readRows('rest').length">
                            <summary class="flex min-h-14 cursor-pointer items-center justify-between text-md font-semibold">{{ __('driver.paper.rest') }}<x-icon name="chevron-down" :size="20" class="group-open:rotate-180" /></summary>
                    @else
                        <div class="rounded-md border border-border bg-surface px-s-4">
                    @endif
                    <dl class="divide-y divide-border">
                        <template x-for="field in readRows('{{ $group }}')" x-bind:key="field.name">
                            <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-s-3 py-s-3" x-bind:data-row="field.name">
                                <dt class="self-end text-sm text-ink-muted" x-text="labels[field.name]"></dt>
                                <dd class="row-start-2 self-start text-md font-semibold break-words"><bdi x-text="shown(field)"></bdi></dd>
                                <dd class="col-start-2 row-span-2 row-start-1">
                                    <button type="button" class="inline-flex size-12 items-center justify-center rounded-sm text-link" x-on:click="edit('{{ $form }}', field.name)" x-bind:aria-label="@js(__('driver.paper.edit')) + ': ' + labels[field.name]" data-edit><x-icon name="pencil" :size="22" /></button>
                                </dd>
                            </div>
                        </template>
                    </dl>
                    @if ($group === 'rest') </details> @else </div> @endif
                @endforeach
            </div>
            <x-driver.button type="submit" data-confirm>{{ __('driver.paper.confirm') }}</x-driver.button>
            <label class="relative flex min-h-14 cursor-pointer items-center justify-center gap-s-2 rounded-sm border-[1.5px] border-border bg-surface text-md font-semibold has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus has-disabled:opacity-60">
                <x-icon name="camera" :size="22" />{{ __('driver.paper.again') }}
                <input type="file" accept="image/*" class="sr-only" x-bind:disabled="busy" x-on:change="upload('{{ $form }}', $el)">
            </label>
            <p class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.{{ $form }}"></p>
        </form>
    </template>
</section>
