{{-- The driver's trip: one big button for the next step, then the road, the places and the stages. --}}
<section data-view="trip" class="flex flex-col gap-s-5" x-bind:data-status="trip?.status.value">
    <template x-if="!trip">
        <div class="flex flex-col items-center gap-s-4 py-s-7 text-center" data-no-trip>
            <x-icon name="route" :size="48" class="text-teal-600" />
            <h1 tabindex="-1" class="heading text-h3 outline-none">{{ __('driver.trip.none') }}</h1>
            <p class="text-md text-ink-muted">{{ __('driver.trip.none_text') }}</p>
            <x-driver.button variant="secondary" x-on:click="show('home')">{{ __('driver.trip.see_loads') }}</x-driver.button>
        </div>
    </template>

    <template x-if="trip">
        <div class="flex flex-col gap-s-5">
            <div class="flex flex-col gap-s-2">
                <p class="text-md text-ink-muted"><span x-text="trip.product"></span> · <bdi dir="ltr" x-text="trip.tracking_no" data-tracking></bdi></p>
                <h1 tabindex="-1" class="heading text-h2 outline-none" x-text="trip.status.label" data-trip-status></h1>
            </div>

            <p x-show="isUnsent(trip.tracking_no)" class="flex items-start gap-s-3 rounded-md bg-amber-100 p-s-4 text-md font-semibold text-navy-900" role="status" data-unsent><x-icon name="hourglass" :size="22" class="mt-1 shrink-0" />{{ __('driver.trip.unsent') }}</p>

            <template x-if="trip.over">
                <p class="flex items-center gap-s-3 rounded-md bg-teal-100 p-s-5 text-lg font-semibold text-navy-900" data-over><x-icon name="circle-check" :size="28" class="shrink-0 text-teal-700" />{{ __('driver.pay.delivered') }}</p>
            </template>

            {{-- بوجر: first in line while the trip waits for it, one line of news afterwards. --}}
            <template x-if="trip.certificate">
                <div class="{{ $card }}" x-bind:data-certificate="trip.certificate.state">
                    <p class="flex items-start gap-s-3 text-md" role="status"><x-icon name="file-text" :size="24" class="mt-1 shrink-0 text-teal-600" /><span x-text="trip.certificate.text"></span></p>
                    <template x-if="['wanted', 'again', 'optional', 'sent'].includes(trip.certificate.state)">
                        <label class="relative flex cursor-pointer items-center justify-center gap-s-3 rounded-sm px-s-5 font-semibold has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus has-disabled:opacity-60"
                            x-bind:class="['wanted', 'again'].includes(trip.certificate.state) ? 'min-h-18 bg-accent text-lg text-navy-900 active:bg-accent-hover' : 'min-h-12 border-[1.5px] border-border text-md'">
                            <x-icon name="camera" :size="26" />
                            <span x-text="uploading === 'certificate' ? @js(__('driver.photos.uploading')) : ['wanted', 'optional'].includes(trip.certificate.state) ? @js(__('driver.trip.certificate.button')) : @js(__('driver.trip.certificate.again_button'))"></span>
                            <input type="file" accept="image/*" class="sr-only" x-bind:disabled="busy" x-on:change="sendPaper('certificate', $el)" data-take-certificate>
                        </label>
                    </template>
                    <p class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.file"></p>
                </div>
            </template>

            {{-- القبان: the factory's scale. The trip does not wait for it. --}}
            <template x-if="trip.weigh_slip">
                <div class="{{ $card }}" x-bind:data-weigh-slip="trip.weigh_slip.state">
                    <p class="flex items-start gap-s-3 text-md" role="status"><x-icon name="file-text" :size="24" class="mt-1 shrink-0 text-teal-600" /><span x-text="trip.weigh_slip.text"></span></p>
                    <template x-if="['wanted', 'sent'].includes(trip.weigh_slip.state)">
                        <label class="relative flex min-h-12 cursor-pointer items-center justify-center gap-s-3 rounded-sm border-[1.5px] border-border px-s-5 text-md font-semibold has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus has-disabled:opacity-60">
                            <x-icon name="camera" :size="26" />
                            <span x-text="uploading === 'weigh_slip' ? @js(__('driver.photos.uploading')) : trip.weigh_slip.state === 'wanted' ? @js(__('driver.trip.weigh_slip.button')) : @js(__('driver.trip.weigh_slip.again_button'))"></span>
                            <input type="file" accept="image/*" class="sr-only" x-bind:disabled="busy" x-on:change="sendPaper('weigh_slip', $el)" data-take-weigh-slip>
                        </label>
                    </template>
                    <p x-show="!trip.certificate" class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.file"></p>
                </div>
            </template>

            {{-- Customs: what a driver at the border waits for, and whom to call there. --}}
            <template x-if="trip.customs && ['at_loading', 'loaded', 'departed', 'at_border', 'customs_cleared'].includes(trip.status.value)">
                <div class="{{ $card }}" x-bind:data-customs="trip.customs.state" x-bind:class="trip.customs.state === 'cleared' && 'border-success!'">
                    <div class="flex items-start gap-s-3">
                        <x-icon name="circle-check" :size="28" class="shrink-0 text-success" x-show="trip.customs.state === 'cleared'" />
                        <x-icon name="hourglass" :size="24" class="mt-1 shrink-0 text-teal-600" x-show="trip.customs.state !== 'cleared'" />
                        <div class="min-w-0" role="status">
                            <p class="text-sm text-ink-muted" x-text="trip.customs.title"></p>
                            <p class="text-lg font-semibold" x-text="trip.customs.text"></p>
                            <p x-show="trip.customs.number" class="text-md">{{ __('customs.app.number') }}: <bdi dir="ltr" x-text="trip.customs.number" data-number></bdi></p>
                            <p x-show="trip.customs.contact" class="text-md text-ink-muted" x-text="trip.customs.contact"></p>
                        </div>
                    </div>
                    <a x-show="trip.customs.phone" x-bind:href="`tel:${trip.customs.phone?.replaceAll(' ', '')}`" class="flex min-h-12 items-center justify-center gap-s-2 rounded-sm border-[1.5px] border-border text-md font-semibold" data-call><x-icon name="phone" :size="20" />{{ __('customs.app.call') }}</a>
                </div>
            </template>

            <x-driver.button x-show="trip.next" x-on:click="report()" class="min-h-18 text-lg" data-step><x-icon name="check" :size="26" /><span x-text="trip.next?.label"></span></x-driver.button>

            {{-- At the customer: a photo of the receipt ends the trip. --}}
            <template x-if="trip.receipt?.state === 'wanted'">
                <div class="{{ $card }}" data-receipt>
                    <p class="flex items-start gap-s-3 text-md"><x-icon name="file-text" :size="24" class="mt-1 shrink-0 text-teal-600" />{{ __('driver.trip.receipt.title') }}</p>
                    <label class="relative flex min-h-18 cursor-pointer items-center justify-center gap-s-3 rounded-sm bg-accent px-s-5 text-lg font-semibold text-navy-900 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus active:bg-accent-hover has-disabled:opacity-60">
                        <x-icon name="camera" :size="26" />
                        <span x-text="uploading === 'receipt' ? @js(__('driver.photos.uploading')) : @js(__('driver.trip.receipt.button'))"></span>
                        <input type="file" accept="image/*" class="sr-only" x-bind:disabled="busy" x-on:change="sendPaper('receipt', $el)" data-take-receipt>
                    </label>
                    <p class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.file"></p>
                    <button type="button" x-show="sure !== 'receipt'" x-on:click="sure = 'receipt'" class="link min-h-11 text-md font-semibold" data-no-receipt>{{ __('driver.trip.receipt.none') }}</button>
                    <div x-show="sure === 'receipt'" class="flex flex-col gap-s-3" role="group" aria-labelledby="d-no-receipt" data-sure>
                        <p id="d-no-receipt" class="text-lg font-semibold">{{ __('driver.trip.receipt.none_sure') }}</p>
                        <x-driver.button variant="ghost" x-on:click="deliveredWithoutReceipt()" data-yes>{{ __('driver.trip.receipt.none_yes') }}</x-driver.button>
                        <x-driver.button variant="secondary" x-on:click="sure = ''">{{ __('driver.back') }}</x-driver.button>
                    </div>
                </div>
            </template>

            @foreach (['from' => 'loading', 'to' => 'delivery'] as $end => $title)
                <div class="{{ $card }}" data-site="{{ $end }}">
                    <div class="flex items-start gap-s-3">
                        <x-icon :name="$end === 'from' ? 'truck' : 'map-pin'" :size="24" class="mt-1 shrink-0 text-teal-600" />
                        <div class="min-w-0">
                            <p class="text-sm text-ink-muted">{{ __('driver.trip.'.$title) }}@if ($end === 'from') · <span x-text="trip.loading_on"></span>@endif</p>
                            <p class="text-lg font-semibold" x-text="trip.{{ $end }}.name"></p>
                            <p class="text-md" x-text="trip.{{ $end }}.place"></p>
                            <p x-show="trip.{{ $end }}.contact" class="text-md text-ink-muted">{{ __('driver.trip.contact') }}: <span x-text="trip.{{ $end }}.contact"></span></p>
                        </div>
                    </div>
                    <div class="flex gap-s-3" x-show="trip.{{ $end }}.phone || trip.{{ $end }}.map">
                        <a x-show="trip.{{ $end }}.phone" x-bind:href="`tel:${trip.{{ $end }}.phone?.replaceAll(' ', '')}`" class="flex min-h-12 flex-1 items-center justify-center gap-s-2 rounded-sm border-[1.5px] border-border text-md font-semibold"><x-icon name="phone" :size="20" />{{ __('driver.trip.call') }}</a>
                        <a x-show="trip.{{ $end }}.map" x-bind:href="trip.{{ $end }}.map" target="_blank" rel="noopener" class="flex min-h-12 flex-1 items-center justify-center gap-s-2 rounded-sm border-[1.5px] border-border text-md font-semibold"><x-icon name="map-pin" :size="20" />{{ __('driver.trip.map') }}</a>
                    </div>
                </div>
            @endforeach

            <dl class="{{ $card }} text-md">
                <div class="flex justify-between gap-s-4"><dt>{{ __('driver.load.weight') }}</dt><dd class="font-semibold" x-text="trip.weight"></dd></div>
                <div class="flex justify-between gap-s-4" x-show="trip.pay"><dt>{{ __('driver.load.pay') }}</dt><dd class="font-semibold" x-text="trip.pay?.text"></dd></div>
                <div class="flex justify-between gap-s-4" x-show="trip.plate"><dt>{{ __('driver.file.truck') }}</dt><dd class="font-semibold"><bdi dir="ltr" x-text="trip.plate"></bdi></dd></div>
            </dl>

            <h2 class="text-lg font-semibold">{{ __('driver.trip.progress') }}</h2>
            <ol class="{{ $card }}" data-stages>
                <template x-for="stage in trip.stages" x-bind:key="stage.value">
                    <li class="flex items-start gap-s-3" x-bind:data-stage="stage.value" x-bind:data-state="stage.state">
                        <span aria-hidden="true" class="mt-1 flex size-6 shrink-0 items-center justify-center rounded-pill border-2"
                            x-bind:class="{ done: 'border-success bg-success text-white', now: 'border-teal-600 bg-teal-600 text-white', skipped: 'border-border bg-sand-200', todo: 'border-border' }[stage.state]"><x-icon name="check" :size="14" x-show="['done', 'now'].includes(stage.state)" /></span>
                        <span>
                            <span class="block text-md" x-bind:class="stage.state === 'now' ? 'font-semibold' : stage.state === 'todo' && 'text-ink-muted'" x-text="stage.label"></span>
                            <span class="block text-sm text-ink-muted" x-show="stage.at"><bdi x-text="stage.at && moment(stage.at)"></bdi></span>
                            <span class="block text-sm font-semibold text-accent-ink" x-show="stage.unsent">{{ __('driver.trip.stage_unsent') }}</span>
                            <span class="block text-sm text-ink-muted" x-show="stage.state === 'skipped'">{{ __('driver.trip.skipped') }}</span>
                        </span>
                    </li>
                </template>
            </ol>

            <p class="flex items-start gap-s-3 text-sm text-ink-muted"><x-icon name="map-pin" :size="20" class="mt-1 shrink-0" />{{ __('driver.trip.place_note') }}</p>

            <template x-if="trip.can_leave">
                <div>
                    <button type="button" x-show="sure !== 'leave'" x-on:click="sure = 'leave'" class="flex min-h-12 w-full items-center justify-center text-md font-semibold text-danger" data-leave>{{ __('driver.trip.leave') }}</button>
                    <div x-show="sure === 'leave'" class="{{ $card }}" role="group" aria-labelledby="d-leave" data-sure>
                        <p id="d-leave" class="text-lg font-semibold">{{ __('driver.trip.leave_sure') }}</p>
                        <p class="text-md">{{ __('driver.trip.leave_text') }}</p>
                        <p x-show="trip.leaving_is_late" class="text-md font-semibold text-danger" data-late>{{ __('driver.trip.leave_late') }}</p>
                        <x-driver.button variant="ghost" x-on:click="leaveTrip()" data-yes>{{ __('driver.trip.leave_yes') }}</x-driver.button>
                        <x-driver.button variant="secondary" x-on:click="sure = ''">{{ __('driver.back') }}</x-driver.button>
                    </div>
                </div>
            </template>
        </div>
    </template>
</section>
