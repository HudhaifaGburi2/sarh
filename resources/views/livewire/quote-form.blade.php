{{--
    Quotation request form (App\Livewire\QuoteForm). Behaviour in resources/js/quote.js
    (quoteForm): submit, WhatsApp window, remembered contact details.
--}}
@php
    $product = $this->product;
    $photo = $this->photo;
    // In the sheet the sections sit under its h2 title; on /quote under the page's h1.
    $sectionHeading = $sheet ? 'h3' : 'h2';
@endphp
<div x-data="quoteForm({ sheet: @js($sheet), whatsapp: @js($whatsappConfigured) })"
    data-popup-title="{{ __('quote.preparing_whatsapp') }}" data-quote-form class="@container">
    @if ($reference)
        <x-quote-success :reference="$reference" :whatsapp-url="$whatsappUrl" :sheet="$sheet"
            :product="$product?->localized('name')" :quantity="$quantity" :destination="$destination" :country="$country" />
    @else
        <form x-on:submit.prevent="send()" novalidate class="flex flex-col gap-s-6">
            {{-- The grade and the photo the visitor was looking at. --}}
            <section aria-labelledby="quote-product-heading" class="flex flex-col gap-s-3">
                <{{ $sectionHeading }} id="quote-product-heading" class="sr-only">{{ __('quote.sections.product') }}</{{ $sectionHeading }}>
                @if ($product && ! $choosingProduct)
                    <div class="flex flex-col gap-s-3 rounded-md border border-border bg-surface-alt p-s-4" data-quote-product="{{ $product->id }}">
                        <div class="flex items-start gap-s-4">
                            @if ($photo)
                                <span class="block w-18 shrink-0 overflow-hidden rounded-sm" data-quote-photo="{{ $photo->id }}">
                                    <x-image :image="$photo->responsiveImage()" :alt="$photo->alt()" ratio="1/1" sizes="72px" :position="$photo->objectPosition()" />
                                </span>
                            @endif
                            <div class="flex min-w-0 flex-1 flex-col gap-s-1">
                                <x-localized :text="$product->category->localized('name')" class="text-xs text-ink-muted" />
                                <x-localized as="p" :text="$product->localized('name')->keepUnits()" class="text-md leading-snug font-semibold" />
                                @if ($product->standard)
                                    <p class="text-xs text-ink-muted"><bdi dir="ltr">{{ $product->standard }}</bdi></p>
                                @endif
                            </div>
                            <button type="button" wire:click="chooseProduct" class="link -mt-s-1 inline-flex min-h-11 shrink-0 items-center text-sm font-semibold" data-quote-change>{{ __('quote.product.change') }}</button>
                        </div>
                        <x-key-specs :specs="$product->keySpecs()->take(3)" class="border-t border-border" />
                    </div>
                @else
                    <x-field id="f-product" :label="__('quote.product.choose')" :optional="true">
                        <div class="relative">
                            <select id="f-product" wire:change="pick($event.target.value)" class="control">
                                <option value="">{{ __('quote.product.choose_placeholder') }}</option>
                                @foreach ($this->productOptions as $category => $options)
                                    <optgroup label="{{ $category }}">
                                        @foreach ($options as $id => $label)
                                            <option value="{{ $id }}" @selected($productId === $id)>{{ $label }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <x-icon name="chevron-down" :size="18" class="pointer-events-none absolute end-s-4 top-1/2 -translate-y-1/2 text-ink-muted" />
                        </div>
                    </x-field>
                @endif
            </section>

            {{-- Contact details. --}}
            <section aria-labelledby="quote-contact-heading" class="flex flex-col gap-s-4">
                <div class="flex flex-wrap items-baseline justify-between gap-s-2">
                    <{{ $sectionHeading }} id="quote-contact-heading" class="heading heading-sub text-h5">{{ __('quote.sections.contact') }}</{{ $sectionHeading }}>
                    <p x-cloak x-show="remembered" class="text-xs text-ink-muted" data-quote-remembered>
                        {{ __('quote.remember.note') }}
                        <button type="button" x-on:click="forget()" class="link font-semibold">{{ __('quote.remember.clear') }}</button>
                    </p>
                </div>
                <div class="grid grid-cols-1 gap-s-4 @lg:grid-cols-2">
                    <x-input name="name" wire:model="name" :label="__('quote.fields.name')" autocomplete="name" required />
                    <x-input name="company" wire:model="company" :label="__('quote.fields.company')" autocomplete="organization" required />
                    <x-select name="country" wire:model="country" :options="$this->countries" :label="__('quote.fields.country')" required
                        x-on:change="$wire.phoneCountry || ($wire.phoneCountry = $event.target.value)" autocomplete="off" />
                    <x-input name="destination" wire:model="destination" :label="__('quote.fields.destination')" :hint="__('quote.fields.destination_hint')" required />

                    {{-- Country code and number; stored in E.164. --}}
                    @php $phoneError = $errors->first('phone') ?: $errors->first('phoneCountry'); @endphp
                    <x-field id="f-phone" :label="__('quote.fields.phone')" :error="$phoneError" :required="true">
                        <div class="flex gap-s-2" dir="ltr" x-data="{ codes: @js($this->dialCodes) }">
                            <div class="control relative flex w-28 shrink-0 items-center justify-between gap-s-1 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus">
                                <span x-text="codes[$wire.phoneCountry] ?? '+'" class="font-semibold">{{ $this->dialCodes[$phoneCountry] ?? '+' }}</span>
                                <x-icon name="chevron-down" :size="16" class="text-ink-muted" />
                                <label for="f-phoneCountry" class="sr-only">{{ __('quote.fields.phone_country') }}</label>
                                <select id="f-phoneCountry" wire:model="phoneCountry" class="absolute inset-0 cursor-pointer opacity-0" dir="{{ LaravelLocalization::getCurrentLocaleDirection() }}">
                                    <option value="">{{ __('quote.fields.phone_country') }}</option>
                                    @foreach ($this->dialCodes as $alpha3 => $code)
                                        <option value="{{ $alpha3 }}">{{ $this->countries[$alpha3] }} &#x2066;{{ $code }}&#x2069;</option>
                                    @endforeach
                                </select>
                            </div>
                            <input id="f-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" wire:model="phone"
                                aria-describedby="f-phone-error" @if ($phoneError) aria-invalid="true" @endif
                                class="control min-w-0 flex-1 rtl:text-right" placeholder="7X XXX XXXX">
                        </div>
                    </x-field>
                    <x-input name="email" type="email" wire:model="email" :label="__('quote.fields.email')" autocomplete="email" inputmode="email" :ltr="true" :optional="true" />
                </div>
            </section>

            {{-- Quantity and delivery. --}}
            <section aria-labelledby="quote-order-heading" class="flex flex-col gap-s-4">
                <{{ $sectionHeading }} id="quote-order-heading" class="heading heading-sub text-h5">{{ __('quote.sections.order') }}</{{ $sectionHeading }}>
                <x-number-unit name="quantity" wire:model="quantity" :label="__('quote.fields.quantity')" required field-class="@lg:max-w-1/2" />
                @if ($this->packingOptions)
                    <x-radio-tiles name="packing" wire:model="packing" :options="$this->packingOptions" :legend="__('quote.fields.packing')" :columns="2" required />
                @endif
                <div class="grid grid-cols-1 gap-s-4 @lg:grid-cols-2">
                    <x-select name="incoterm" wire:model="incoterm" :options="$this->incoterms" :label="__('quote.fields.incoterm')" :optional="true" />
                    <x-select name="deliveryWindow" wire:model="deliveryWindow" :options="$this->months" :label="__('quote.fields.delivery_window')"
                        :placeholder="__('quote.fields.delivery_window_placeholder')" :optional="true" />
                    <x-select name="payment" wire:model="payment" :options="$this->payments" :label="__('quote.fields.payment')" :optional="true" />
                </div>
                <x-textarea name="notes" wire:model="notes" :label="__('quote.fields.notes')" :hint="__('quote.fields.notes_hint')" :optional="true" :rows="3" />
            </section>

            <x-checkbox name="consent" wire:model="consent" :label="__('quote.fields.consent')" required />

            {{-- Honeypot: off-screen and hidden from assistive technology. --}}
            <div class="absolute -start-[200vw] size-px overflow-hidden" aria-hidden="true">
                <label for="f-trap">{{ __('quote.fields.website') }}</label>
                <input id="f-trap" type="text" wire:model="trap" tabindex="-1" autocomplete="off">
            </div>

            @if ($turnstileKey)
                <div wire:ignore x-data="turnstile(@js($turnstileKey))" class="min-h-16"></div>
            @endif

            @if ($errors->has('form') || $errors->has('turnstileToken'))
                <p role="alert" class="flex items-start gap-s-2 rounded-sm border border-danger bg-danger/10 p-s-4 text-sm font-medium text-danger" data-quote-alert>
                    <x-icon name="circle-alert" :size="18" class="mt-0.5 shrink-0" />
                    <span>{{ $errors->first('form') ?: $errors->first('turnstileToken') }}</span>
                </p>
            @endif

            <div @class([
                'flex flex-col gap-s-3',
                'sticky -bottom-s-5 z-1 -mx-s-6 border-t border-border bg-surface-alt px-s-6 py-s-4 pb-[max(var(--s-4),env(safe-area-inset-bottom))]' => $sheet,
            ])>
                <x-button type="submit" :variant="$whatsappConfigured ? 'whatsapp' : 'primary'" size="lg" :icon="$whatsappConfigured ? 'whatsapp' : null"
                    class="w-full" x-bind:disabled="sending" x-bind:aria-busy="sending" data-quote-submit>
                    <span x-show="!sending">{{ $whatsappConfigured ? __('quote.submit') : __('quote.submit_no_whatsapp') }}</span>
                    <span x-cloak x-show="sending">{{ __('quote.sending') }}</span>
                </x-button>
            </div>
        </form>
    @endif
</div>
