{{-- What the driver is owed, and every trip behind them with its pay. A missing receipt can still be sent here. --}}
<section data-view="pay" class="flex flex-col gap-s-5">
    <div x-show="thanks" class="flex items-center gap-s-3 rounded-md bg-teal-100 p-s-5 text-lg font-semibold text-navy-900" role="status" data-thanks>
        <x-icon name="circle-check" :size="28" class="shrink-0 text-teal-700" />{{ __('driver.pay.delivered') }}
    </div>
    <h1 tabindex="-1" class="heading text-h2 outline-none">{{ __('driver.pay.title') }}</h1>

    <p x-show="!history && !online" class="text-md">{{ __('driver.offline_start_text') }}</p>
    <div x-show="!history && online" class="flex justify-center py-s-7 text-teal-600" role="status">
        <x-icon name="loader-circle" :size="32" class="animate-spin motion-reduce:animate-none" :label="__('driver.loading')" />
    </div>

    <template x-if="history && !history.data.length">
        <div class="flex flex-col items-center gap-s-3 py-s-6 text-center" data-no-history>
            <x-icon name="banknote" :size="48" class="text-teal-600" />
            <p class="text-lg font-semibold">{{ __('driver.pay.none') }}</p>
            <p class="text-md text-ink-muted">{{ __('driver.pay.none_text') }}</p>
        </div>
    </template>

    <template x-if="history?.data.length">
        <div class="flex flex-col gap-s-5">
            <div class="grid grid-cols-2 gap-s-4">
                <div class="{{ $card }}" data-owed>
                    <p class="text-md text-ink-muted">{{ __('driver.pay.owed') }}</p>
                    <template x-for="sum in history.owed" x-bind:key="sum.currency"><p class="text-h3 font-semibold" x-text="sum.text"></p></template>
                    <p x-show="!history.owed.length" class="text-md">{{ __('driver.pay.nothing_owed') }}</p>
                </div>
                <div class="{{ $card }}" data-delivered>
                    <p class="text-md text-ink-muted">{{ __('driver.pay.trips') }}</p>
                    <p class="text-h3 font-semibold" x-text="history.delivered"></p>
                </div>
            </div>
            <p class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.file"></p>
            <ul class="flex flex-col gap-s-4">
                <template x-for="past in history.data" x-bind:key="past.tracking_no">
                    <li class="{{ $card }}" x-bind:data-past="past.tracking_no" x-bind:data-pay="past.pay.state">
                        <div class="flex items-start justify-between gap-s-4">
                            <div class="min-w-0">
                                <p class="text-md font-semibold" x-text="past.product"></p>
                                <p class="text-md" x-text="past.to"></p>
                                <p class="text-sm text-ink-muted"><span x-text="past.date && day(past.date)"></span> · <span x-text="past.weight"></span></p>
                                <p class="text-sm text-ink-muted"><bdi dir="ltr" x-text="past.tracking_no"></bdi><span x-show="past.status.value === 'cancelled'"> · <span x-text="past.status.label"></span></span></p>
                            </div>
                            <p class="shrink-0 text-end">
                                <span class="block text-lg font-semibold" x-show="past.pay.fee" x-text="past.pay.fee"></span>
                                <span class="inline-block rounded-pill px-s-3 py-1 text-sm font-semibold" x-show="past.pay.state !== 'none'" x-text="past.pay.text"
                                    x-bind:class="{ paid: 'bg-teal-100 text-teal-700', due: 'bg-amber-100 text-navy-900', part: 'bg-amber-100 text-navy-900' }[past.pay.state] ?? 'bg-sand-200 text-ink'"></span>
                            </p>
                        </div>
                        <dl x-show="past.pay.payments?.length" class="flex flex-col gap-s-2 border-t border-border pt-s-3 text-md">
                            <template x-for="(payment, index) in past.pay.payments ?? []" x-bind:key="index">
                                <div class="flex justify-between gap-s-4" data-payment><dt class="text-ink-muted">{{ __('driver.pay.payment') }} <span x-text="day(payment.on)"></span> · <span x-text="payment.method"></span></dt><dd class="shrink-0 font-semibold" x-text="payment.amount"></dd></div>
                            </template>
                            <div class="flex justify-between gap-s-4" x-show="past.pay.left"><dt>{{ __('driver.pay.left') }}</dt><dd class="font-semibold" x-text="past.pay.left"></dd></div>
                        </dl>
                        <p x-show="isUnsent(past.tracking_no)" class="text-md font-semibold text-accent-ink" data-unsent>{{ __('driver.pay.unsent') }}</p>
                        <template x-if="['wanted', 'sent'].includes(past.receipt?.state) && !isUnsent(past.tracking_no)">
                            <div class="flex flex-col gap-s-3 border-t border-border pt-s-3" x-bind:data-receipt="past.receipt.state">
                                <p class="text-md" x-text="past.receipt.text"></p>
                                <label class="relative flex min-h-12 cursor-pointer items-center justify-center gap-s-3 rounded-sm border-[1.5px] border-border px-s-4 text-md font-semibold has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus has-disabled:opacity-60">
                                    <x-icon name="camera" :size="22" />
                                    <span x-text="past.receipt.state === 'wanted' ? @js(__('driver.pay.receipt.button')) : @js(__('driver.pay.receipt.again'))"></span>
                                    <input type="file" accept="image/*" class="sr-only" x-bind:disabled="busy" x-on:change="sendPaper('receipt', $el, past.tracking_no)" data-take-receipt>
                                </label>
                            </div>
                        </template>
                    </li>
                </template>
            </ul>
        </div>
    </template>

    @include('driver.partials.pay-method')
</section>
