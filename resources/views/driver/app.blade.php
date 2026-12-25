{{--
    The driver app: one page, every screen inside it, shown by resources/js/driver.js. No
    personal data is printed here, because phones keep a copy for opening without internet.
--}}
@php
    $documents = \App\Enums\DriverDocument::cases();
    $governorates = collect(\App\Enums\Governorate::cases())->mapWithKeys(fn ($case) => [$case->value => $case->getLabel()])->all();
    $countryNames = collect(config('sarh.driver_countries'))->mapWithKeys(fn ($code) => [$code => \App\Support\Countries::name($code)]);
    $missing = [...__('driver.steps'), ...collect($documents)->mapWithKeys(fn ($case) => [$case->value => $case->getLabel()])];
    $other = $locale === 'ar' ? 'en' : 'ar';
    // What a photo can be asked about: every row of the form, and the licence.
    $rows = ['full_name', 'birth_date', 'birth_place', 'governorate', 'neighbourhood', 'address', 'ration_card_no', 'national_id', 'national_id_issuer', 'civil_register',
        'mother_name', 'wife_name', 'plate_number', 'plate_letter', 'plate_region_code', 'make', 'colour', 'model_year', 'owner_name', 'chassis_no', 'registration_no',
        'registration_expires_on', 'phone', 'residence_address', 'residence_card_no', 'residence_card_issuer', 'licence_no', 'licence_class', 'licence_expires_on'];
    $labels = [...collect($rows)->mapWithKeys(fn ($row) => [$row => __("logistics.fields.{$row}")]), 'governorates' => $governorates];
    $card = 'flex flex-col gap-s-4 rounded-md border border-border bg-surface p-s-5';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ __('driver.app_name') }}</title>
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="{{ \App\Support\BrandTokens::get('navy-900') }}">
    <meta name="apple-mobile-web-app-title" content="{{ __('driver.app_short_name') }}">
    <meta name="format-detection" content="telephone=no">
    <link rel="manifest" href="{{ route('driver.manifest', $locale) }}" crossorigin="use-credentials">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    @foreach ($preload as $font)
        <link rel="preload" as="font" type="font/woff2" crossorigin href="{{ Vite::asset("resources/fonts/{$font}.woff2") }}">
    @endforeach
    @vite(['resources/css/app.css', 'resources/js/driver.js'])
</head>
<body class="min-h-svh bg-bg text-ink antialiased" x-data="driverApp(@js(['offline' => __('driver.offline_action'), 'failed' => __('driver.failed'), 'signedOut' => __('driver.signed_out'), 'unsent' => __('driver.unsent_first'), 'paper' => ['wanted' => __('driver.trip.certificate.wanted'), 'kept' => __('driver.trip.certificate.unsent'), 'slip' => __('driver.trip.weigh_slip.unsent'), 'slipWanted' => __('driver.trip.weigh_slip.wanted')], 'numbers' => $locale === 'ar' ? 'ar-IQ-u-nu-latn' : 'en-GB', 'pushKey' => config('webpush.vapid.public_key'), 'invite' => __('loyalty.app.invite_message')]), @js($labels))">
    @include('partials.icon-sprite')

    <header class="sticky top-0 z-(--z-nav) bg-navy-900 pt-[env(safe-area-inset-top)] text-sand-50">
        <div class="mx-auto flex h-16 max-w-xl items-center justify-between gap-s-4 px-s-5">
            <x-logo variant="reverse" :width="160" />
            <button type="button" x-show="me?.status === 'approved' && view !== 'loading'" x-cloak x-on:click="openTab('news')" data-bell x-bind:data-unread="unread"
                class="relative ms-auto flex size-11 items-center justify-center rounded-sm" x-bind:aria-label="@js(__('news.open')).replace(':count', unread)">
                <x-icon name="bell" :size="26" />
                <span x-show="unread" aria-hidden="true" x-text="unread > 9 ? '9+' : unread" class="absolute end-0 top-0 flex h-5 min-w-5 items-center justify-center rounded-pill bg-accent px-1 text-xs font-semibold text-navy-900"></span>
            </button>
            <a href="{{ $other === 'ar' ? '/driver' : "/driver/{$other}" }}" lang="{{ $other }}" class="inline-flex min-h-11 items-center px-s-2 text-sm font-semibold">{{ __('driver.other_language') }}</a>
        </div>
        <p x-show="!online" x-cloak role="status" class="flex items-center justify-center gap-s-2 bg-amber-100 px-s-5 py-s-2 text-sm font-semibold text-navy-900" data-offline>
            <x-icon name="wifi-off" :size="18" />{{ __('driver.offline') }}
        </p>
    </header>

    <main class="mx-auto flex max-w-xl flex-col gap-s-6 px-s-5 pt-s-6 pb-32">
        <p x-show="notice" x-cloak x-text="notice" role="alert" class="rounded-sm border-s-4 border-danger bg-surface p-s-4 text-md font-semibold text-danger" data-notice></p>

        <div x-show="view === 'loading'" class="flex justify-center py-s-9 text-teal-600" role="status">
            <x-icon name="loader-circle" :size="36" class="animate-spin motion-reduce:animate-none" :label="__('driver.loading')" />
        </div>

        <section x-show="view === 'offline'" x-cloak data-view="offline" class="flex flex-col items-center gap-s-4 py-s-8 text-center">
            <x-icon name="wifi-off" :size="48" class="text-ink-muted" />
            <h1 tabindex="-1" class="heading text-h3 outline-none">{{ __('driver.offline_start') }}</h1>
            <p class="text-md">{{ __('driver.offline_start_text') }}</p>
            <x-driver.button variant="secondary" x-on:click="load()">{{ __('driver.retry') }}</x-driver.button>
        </section>

        {{-- Sign-in --}}
        <section x-show="view === 'phone'" x-cloak data-view="phone" class="flex flex-col gap-s-6">
            <div class="flex flex-col gap-s-3">
                <h1 tabindex="-1" class="heading text-h2 outline-none">{{ __('driver.welcome.title') }}</h1>
                <p class="text-lg text-ink-muted">{{ __('driver.welcome.text') }}</p>
            </div>
            @if ($open)
                <form x-on:submit.prevent="sendCode()" novalidate class="flex flex-col gap-s-5">
                    <x-driver.input name="phone" model="phone" :label="__('driver.welcome.phone')" type="tel" inputmode="tel" autocomplete="tel" placeholder="0770 000 0000" ltr />
                    <x-driver.button type="submit" data-send><x-icon name="whatsapp" :size="22" />{{ __('driver.welcome.send') }}</x-driver.button>
                </form>
            @else
                <p class="rounded-md bg-surface p-s-5 text-md" data-closed>{{ __('driver.welcome.closed') }}</p>
                <x-button variant="whatsapp" size="lg" :href="\App\Support\WhatsApp::link()" :navigate="false">{{ __('driver.file.help') }}</x-button>
            @endif
        </section>

        <section x-show="view === 'code'" x-cloak data-view="code" class="flex flex-col gap-s-6">
            <div class="flex flex-col gap-s-3">
                <h1 tabindex="-1" class="heading text-h2 outline-none">{{ __('driver.code.title') }}</h1>
                <p class="text-md" x-show="wasSent">{{ __('driver.code.text') }} <bdi dir="ltr" class="font-semibold" x-text="sentTo"></bdi></p>
                @if ($chat)
                    <p class="text-md" x-show="! wasSent">{{ __('driver.code.chat_text') }} <bdi dir="ltr" class="font-semibold" x-text="sentTo"></bdi></p>
                    <x-button variant="whatsapp" size="lg" icon="whatsapp" :href="$chat" target="_blank" rel="noopener" :navigate="false" data-chat-code>{{ __('driver.code.chat') }}</x-button>
                @endif
            </div>
            <form x-on:submit.prevent="verify()" novalidate class="flex flex-col gap-s-5">
                <div class="flex flex-col gap-s-2">
                    <label for="d-code" class="sr-only">{{ __('driver.code.title') }}</label>
                    <input id="d-code" x-model="code" dir="ltr" inputmode="numeric" autocomplete="one-time-code" maxlength="7" aria-describedby="d-code-error"
                        x-bind:aria-invalid="!!errors.code" class="control h-18 text-center text-h3 font-semibold tracking-[.4em]">
                    <p id="d-code-error" class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.code ?? errors.phone"></p>
                </div>
                <x-driver.button type="submit" data-verify>{{ __('driver.code.verify') }}</x-driver.button>
                <x-driver.button variant="ghost" x-show="wasSent && wait <= 0" x-on:click="sendCode()">{{ __('driver.code.resend') }}</x-driver.button>
                <p x-show="wait > 0" class="text-center text-md text-ink-muted">{{ __('driver.code.resend_in') }} <bdi dir="ltr" x-text="wait"></bdi></p>
                <button type="button" class="link min-h-11 text-md font-semibold" x-on:click="show('phone')">{{ __('driver.code.change') }}</button>
            </form>
        </section>

        {{-- Registration: the paper form first, then what it does not say --}}
        <template x-if="view === 'paper'">
            @include('driver.partials.paper')
        </template>

        <template x-if="view === 'step'">
            <section data-view="step" class="flex flex-col gap-s-6" x-bind:data-step="step">
                <div class="flex flex-col gap-s-3" x-show="me.editable">
                    <div class="flex items-center justify-between gap-s-4 text-md text-ink-muted">
                        <span x-text="@js(__('driver.step')).replace(':n', stepNumber)"></span>
                        <button type="button" class="link min-h-11 font-semibold" x-on:click="back()">{{ __('driver.back') }}</button>
                    </div>
                    <div class="grid grid-cols-4 gap-s-2" aria-hidden="true">
                        @for ($i = 1; $i <= 4; $i++)
                            <span class="h-1.5 rounded-pill" x-bind:class="stepNumber >= {{ $i }} ? 'bg-teal-600' : 'bg-sand-300'"></span>
                        @endfor
                    </div>
                </div>
                <h1 tabindex="-1" class="heading text-h2 outline-none" x-text="@js(__('driver.steps'))[step]"></h1>

                <form x-show="step !== 'photos'" x-on:submit.prevent="saveStep()" novalidate class="flex flex-col gap-s-5">
                    <template x-if="step === 'personal'">
                        <div class="flex flex-col gap-s-5">
                            @include('driver.partials.country')
                            <x-driver.input name="full_name" :label="__('logistics.fields.full_name')" autocomplete="name" />
                            <x-driver.input name="birth_date" type="date" :label="__('logistics.fields.birth_date')" />
                            <x-driver.input name="birth_place" :label="__('logistics.fields.birth_place')" optional />
                            <div x-show="isIraqi()"><x-driver.input name="governorate" :label="__('logistics.fields.governorate')" :options="$governorates" /></div>
                            <x-driver.input name="address" :label="__('logistics.fields.address')" masked autocomplete="street-address" />
                            <x-driver.input name="national_id" :label="__('logistics.fields.national_id')" masked ltr autocomplete="off" />
                            <p x-show="isIraqi() && !me.masked.national_id" class="-mt-s-3 text-sm text-ink-muted">{{ __('driver.hints.national_id') }}</p>
                            <x-driver.input name="residence_card_no" :label="__('logistics.fields.residence_card_no')" masked optional ltr autocomplete="off" />
                            <x-driver.input name="licence_no" :label="__('logistics.fields.licence_no')" masked optional ltr autocomplete="off" />
                            <x-driver.input name="licence_class" :label="__('logistics.fields.licence_class')" optional />
                            <x-driver.input name="licence_expires_on" type="date" :label="__('logistics.fields.licence_expires_on')" optional />
                            <x-driver.input name="passport_no" :label="__('logistics.fields.passport_no')" :hint="__('driver.hints.passport')" masked optional ltr autocomplete="off" />
                            <x-driver.input name="passport_expires_on" type="date" :label="__('logistics.fields.passport_expires_on')" optional />
                        </div>
                    </template>

                    <template x-if="step === 'truck'">
                        <div class="flex flex-col gap-s-5">
                            <fieldset class="flex flex-col gap-s-3">
                                <legend class="mb-s-3 text-md font-semibold">{{ __('logistics.fields.ownership') }}</legend>
                                @foreach (\App\Enums\TruckOwnership::cases() as $case)
                                    <label class="flex min-h-14 items-center gap-s-3 rounded-sm border-[1.5px] border-border bg-surface px-s-4 text-md font-semibold has-checked:border-teal-600 has-checked:bg-teal-100/50"
                                        @if ($case === \App\Enums\TruckOwnership::Company) x-show="options.carriers.length || form.ownership === 'company'" @endif>
                                        <input type="radio" name="ownership" value="{{ $case->value }}" x-model="form.ownership" class="size-5 accent-teal-600">{{ $case->getLabel() }}
                                    </label>
                                @endforeach
                            </fieldset>
                            <div x-show="form.ownership === 'company'">
                                <x-driver.input name="organization_id" :label="__('logistics.fields.carrier')" :options="[]">
                                    <template x-for="carrier in options.carriers" x-bind:key="carrier.id">
                                        <option x-bind:value="carrier.id" x-text="carrier.name" x-bind:selected="carrier.id === Number(form.organization_id)"></option>
                                    </template>
                                </x-driver.input>
                            </div>
                            <div x-show="form.ownership === 'other'"><x-driver.input name="owner_name" :label="__('logistics.fields.owner_name')" /></div>
                            <x-driver.input name="plate_number" :label="__('logistics.fields.plate_number')"  ltr autocomplete="off" />
                            <p class="-mt-s-3 text-sm text-ink-muted" x-text="isIraqi() ? @js(__('driver.hints.plate')) : @js(__('driver.hints.plate_syria'))"></p>
                            <div x-show="isIraqi()" class="grid grid-cols-2 gap-s-4">
                                <x-driver.input name="plate_letter" :label="__('logistics.fields.plate_letter')" ltr maxlength="3" autocomplete="off" />
                                <x-driver.input name="plate_region_code" :label="__('logistics.fields.plate_region_code')" ltr inputmode="numeric" maxlength="2" autocomplete="off" />
                            </div>
                            <x-driver.input name="trailer_plate" :label="__('logistics.fields.trailer_plate')" optional autocomplete="off" />
                            <x-driver.input name="make" :label="__('logistics.fields.make')" :hint="__('driver.hints.make')" />
                            <div class="grid grid-cols-2 gap-s-4">
                                <x-driver.input name="colour" :label="__('logistics.fields.colour')" optional />
                                <x-driver.input name="model_year" :label="__('logistics.fields.model_year')" optional ltr inputmode="numeric" maxlength="4" />
                            </div>
                            <x-driver.input name="chassis_no" :label="__('logistics.fields.chassis_no')" optional ltr autocomplete="off" />
                            <x-driver.input name="registration_no" :label="__('logistics.fields.registration_no')" ltr autocomplete="off" />
                            <x-driver.input name="registration_expires_on" type="date" :label="__('logistics.fields.registration_expires_on')" />
                            <x-driver.input name="insurance_expires_on" type="date" :label="__('logistics.fields.insurance_expires_on')" optional />
                            <div x-show="isIraqi()" class="flex flex-col gap-s-5">
                                <x-driver.input name="tank_capacity_l" :label="__('logistics.fields.tank_capacity')" optional ltr inputmode="numeric" />
                                <x-driver.input name="is_heated" :label="__('logistics.fields.is_heated')" optional :options="['1' => __('driver.yes'), '0' => __('driver.no')]" />
                            </div>
                        </div>
                    </template>

                    <template x-if="step === 'work'">
                        <div class="flex flex-col gap-s-6">
                            <fieldset x-show="me.editable && form.body" class="flex flex-col gap-s-3" data-body>
                                <legend class="mb-s-3 text-lg font-semibold">{{ __('driver.body') }}</legend>
                                <div class="grid grid-cols-2 gap-s-3">
                                    @foreach (\App\Enums\TruckBody::cases() as $case)
                                        <label class="flex min-h-14 items-center gap-s-3 rounded-sm border-[1.5px] border-border bg-surface px-s-4 text-md font-semibold has-checked:border-teal-600 has-checked:bg-teal-100/50">
                                            <input type="radio" name="body" value="{{ $case->value }}" x-model="form.body" class="size-5 shrink-0 accent-teal-600">{{ $case->getLabel() }}
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                            <div class="flex flex-col gap-s-3" x-show="options.products.length" role="group" aria-labelledby="d-products">
                                <h2 id="d-products" class="text-lg font-semibold">{{ __('driver.products') }}</h2>
                                <template x-for="group in options.products" x-bind:key="group.name">
                                    <div class="{{ $card }}">
                                        <label class="flex min-h-11 items-center gap-s-3 text-md font-semibold">
                                            <input type="checkbox" class="size-6 shrink-0 accent-teal-600" x-bind:checked="hasAll(group.items)" x-on:change="toggleAll(group.items)" data-all>
                                            <span><span x-text="group.name"></span> <span class="font-normal text-ink-muted">({{ __('driver.select_all') }})</span></span>
                                        </label>
                                        <div class="flex flex-wrap gap-s-2">
                                            <template x-for="item in group.items" x-bind:key="item.id">
                                                <button type="button" x-on:click="toggle('products', item.id)" x-bind:aria-pressed="form.products.includes(item.id)" x-text="item.name"
                                                    class="min-h-11 rounded-sm border-[1.5px] border-border bg-surface px-s-4 py-s-2 text-start text-md aria-pressed:border-teal-600 aria-pressed:bg-teal-100 aria-pressed:font-semibold"></button>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                                <p class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.products"></p>
                            </div>
                            <div class="flex flex-col gap-s-3" role="group" aria-labelledby="d-countries">
                                <h2 id="d-countries" class="text-lg font-semibold">{{ __('driver.countries') }}</h2>
                                <div class="grid grid-cols-2 gap-s-3">
                                    <template x-for="country in options.countries" x-bind:key="country.code">
                                        <button type="button" x-on:click="toggle('countries', country.code)" x-bind:aria-pressed="form.countries.includes(country.code)" x-text="country.name" x-bind:data-country="country.code"
                                            class="min-h-14 rounded-sm border-[1.5px] border-border bg-surface px-s-4 text-md aria-pressed:border-teal-600 aria-pressed:bg-teal-100 aria-pressed:font-semibold"></button>
                                    </template>
                                </div>
                                <p class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.countries"></p>
                            </div>
                        </div>
                    </template>

                    <x-driver.button type="submit" data-save><span x-text="me.editable ? @js(__('driver.next')) : @js(__('driver.save'))"></span></x-driver.button>
                </form>

                <div x-show="step === 'photos'" class="flex flex-col gap-s-5">
                    <p class="text-md">{{ __('driver.photos.text') }}</p>
                    @include('driver.partials.documents')
                    <p class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.form"></p>
                    <div x-show="me.missing.length" class="rounded-md bg-amber-100 p-s-4 text-md text-navy-900" data-missing>
                        <p class="font-semibold">{{ __('driver.incomplete') }}</p>
                        <ul class="list-disc ps-s-5">
                            <template x-for="item in me.missing" x-bind:key="item"><li x-text="@js($missing)[item]"></li></template>
                        </ul>
                    </div>
                    <x-driver.button x-show="!me.missing.length" x-on:click="submit()" data-submit>{{ __('driver.submit') }}</x-driver.button>
                </div>
            </section>
        </template>

        {{-- Home --}}
        <template x-if="view === 'home'">
            <section data-view="home" class="flex flex-col gap-s-5" x-bind:data-status="me.status">
                <div x-show="install" class="{{ $card }}" data-install>
                    <p class="flex items-center gap-s-2 text-md font-semibold"><x-icon name="download" :size="22" class="text-teal-600" />{{ __('driver.install.title') }}</p>
                    <p x-show="install === 'ios'" class="flex items-start gap-s-2 text-md"><x-icon name="share" :size="22" class="mt-1 text-teal-600" />{{ __('driver.install.ios') }}</p>
                    <div class="flex gap-s-3">
                        <x-driver.button x-show="install === 'prompt'" x-on:click="installNow()">{{ __('driver.install.button') }}</x-driver.button>
                        <x-driver.button variant="ghost" x-on:click="installLater()">{{ __('driver.install.later') }}</x-driver.button>
                    </div>
                </div>

                <template x-if="['submitted', 'approved'].includes(me.status) && !install">
                    @include('driver.partials.push', ['always' => false])
                </template>

                <div x-show="me.status === 'draft'" class="flex flex-col gap-s-5">
                    <h1 tabindex="-1" class="heading text-h2 outline-none">{{ __('driver.home.draft') }}</h1>
                    <p class="text-lg text-ink-muted">{{ __('driver.home.draft_text') }}</p>
                    <x-driver.button x-on:click="resume()" data-continue>{{ __('driver.home.continue') }}</x-driver.button>
                </div>

                <div x-show="me.status === 'submitted'" class="flex flex-col gap-s-4">
                    <x-icon name="clock" :size="48" class="text-teal-600" />
                    <h1 tabindex="-1" class="heading text-h2 outline-none">{{ __('driver.home.submitted') }}</h1>
                    <p class="text-lg text-ink-muted">{{ __('driver.home.submitted_text') }}</p>
                    <template x-if="canAddLater()">
                        <div class="flex flex-col gap-s-3" data-add-later>
                            <h2 class="text-lg font-semibold">{{ __('driver.file.papers') }}</h2>
                            <p class="text-md">{{ __('driver.photos.text') }}</p>
                            @include('driver.partials.documents')
                        </div>
                    </template>
                </div>

                <div x-show="me.status === 'rejected'" class="flex flex-col gap-s-5">
                    <h1 tabindex="-1" class="heading text-h2 outline-none">{{ __('driver.home.rejected') }}</h1>
                    <p class="rounded-md bg-amber-100 p-s-4 text-lg text-navy-900" x-text="me.reason" data-reason></p>
                    <x-driver.button x-on:click="resume()">{{ __('driver.home.fix') }}</x-driver.button>
                </div>

                <template x-if="me.status === 'approved'">
                    <div class="flex flex-col gap-s-5">
                        <div class="flex items-center gap-s-3">
                            <x-icon name="circle-check" :size="32" class="text-success" />
                            <div>
                                <p class="text-sm text-ink-muted">{{ __('driver.home.approved') }}</p>
                                <p class="text-lg font-semibold" x-text="me.name ?? me.personal?.full_name"></p>
                            </div>
                        </div>
                        <button type="button" role="switch" x-bind:aria-checked="me.available" x-bind:disabled="busy" x-on:click="setAvailable(!me.available)" data-available
                            class="group flex min-h-20 w-full items-center justify-between gap-s-4 rounded-md border-2 border-border bg-surface p-s-5 text-start aria-checked:border-teal-600 aria-checked:bg-teal-100">
                            <span>
                                <span class="block text-lg font-semibold">{{ __('driver.home.available') }}</span>
                                <span class="block text-md text-ink-muted" x-text="me.available ? @js(__('driver.home.available_on')) : @js(__('driver.home.available_off'))"></span>
                            </span>
                            <span aria-hidden="true" class="relative h-9 w-16 shrink-0 rounded-pill bg-navy-300 group-aria-checked:bg-teal-600">
                                <span class="absolute start-1 top-1 size-7 rounded-pill bg-white transition-[inset-inline-start] duration-(--dur-2) group-aria-checked:start-8"></span>
                            </span>
                        </button>
                        <button type="button" x-show="me.loyalty" x-on:click="openTab('points')" data-open-points
                            class="flex min-h-16 w-full items-center gap-s-4 rounded-md border border-border bg-surface px-s-5 py-s-3 text-start active:bg-surface-alt">
                            <x-icon name="star" :size="28" class="shrink-0 text-accent-ink" />
                            <span class="min-w-0 flex-1"><span class="block text-md font-semibold">{{ __('loyalty.app.open') }}</span><span class="block text-md text-ink-muted"><span x-text="me.loyalty?.points"></span> · <span x-text="me.loyalty?.level"></span></span></span>
                            <x-icon name="chevron-right" :size="24" class="shrink-0" />
                        </button>
                        @include('driver.partials.loads')
                    </div>
                </template>
            </section>
        </template>

        <template x-if="view === 'load' && open.product">
            @include('driver.partials.load')
        </template>

        <template x-if="view === 'trip'">
            @include('driver.partials.trip')
        </template>

        <template x-if="view === 'pay'">
            @include('driver.partials.pay')
        </template>

        <template x-if="view === 'news'">
            @include('driver.partials.news')
        </template>

        <template x-if="view === 'points'">
            @include('driver.partials.points')
        </template>

        {{-- My file --}}
        <template x-if="view === 'file' && me.personal">
            <section data-view="file" class="flex flex-col gap-s-5">
                <h1 tabindex="-1" class="heading text-h2 outline-none">{{ __('driver.file.title') }}</h1>
                <dl class="{{ $card }} text-md">
                    <div><dt class="text-sm text-ink-muted">{{ __('logistics.fields.full_name') }}</dt><dd class="font-semibold" x-text="me.personal.full_name"></dd></div>
                    <div><dt class="text-sm text-ink-muted">{{ __('logistics.fields.phone') }}</dt><dd class="font-semibold"><bdi dir="ltr" x-text="me.phone"></bdi></dd></div>
                    <div><dt class="text-sm text-ink-muted">{{ __('driver.file.truck') }}</dt><dd class="font-semibold"><span x-text="me.truck.make"></span> <bdi dir="ltr" x-text="me.plate"></bdi></dd></div>
                    <div x-show="me.company"><dt class="text-sm text-ink-muted">{{ __('driver.file.company') }}</dt><dd class="font-semibold" x-text="me.company"></dd></div>
                </dl>
                <h2 class="text-lg font-semibold">{{ __('driver.file.expiries') }}</h2>
                <dl class="{{ $card }} text-md">
                    @foreach (['personal.licence_expires_on' => 'licence', 'truck.registration_expires_on' => 'registration', 'truck.insurance_expires_on' => 'insurance', 'personal.passport_expires_on' => 'passport'] as $field => $paper)
                        <div class="flex justify-between gap-s-4" x-show="me.{{ $field }}"><dt>{{ __('logistics.expiry.'.$paper) }}</dt><dd class="font-semibold"><bdi dir="ltr" x-text="me.{{ $field }}"></bdi></dd></div>
                    @endforeach
                </dl>
                @include('driver.partials.push', ['always' => true])
                <h2 class="text-lg font-semibold">{{ __('driver.file.work') }}</h2>
                <p class="text-md" x-text="me.work.countries.map((code) => @js($countryNames)[code]).join(@js(\App\Support\Locales::listSeparator($locale)))"></p>
                <x-driver.button variant="secondary" x-on:click="openStep('work')" data-edit-work>{{ __('driver.file.edit_work') }}</x-driver.button>
                <h2 class="text-lg font-semibold">{{ __('driver.file.papers') }}</h2>
                @include('driver.partials.documents')
                <p class="text-md text-ink-muted">{{ __('driver.file.change') }}</p>
            </section>
        </template>

        <p x-show="view === 'file' && me && !me.personal" x-cloak class="text-md">{{ __('driver.offline_start_text') }}</p>

        <div x-show="me && ['home', 'load', 'trip', 'pay', 'news', 'points', 'file', 'paper'].includes(view)" x-cloak class="flex flex-col gap-s-3 border-t border-border pt-s-5">
            <a href="{{ \App\Support\WhatsApp::link() }}" class="flex min-h-12 items-center gap-s-2 text-md font-semibold text-link"><x-icon name="whatsapp" :size="22" />{{ __('driver.file.help') }}</a>
            <button type="button" x-on:click="signOut()" class="flex min-h-12 items-center text-md font-semibold text-ink-muted" data-sign-out>{{ __('driver.file.sign_out') }}</button>
        </div>
    </main>

    <nav x-show="me?.status === 'approved' && ['home', 'load', 'trip', 'pay', 'news', 'points', 'file'].includes(view)" x-cloak aria-label="{{ __('driver.app_name') }}"
        class="fixed inset-x-0 bottom-0 z-(--z-nav) border-t border-border bg-surface pb-[env(safe-area-inset-bottom)]">
        <div class="mx-auto grid max-w-xl grid-cols-4">
            @foreach (['home' => 'truck', 'trip' => 'route', 'pay' => 'banknote', 'file' => 'user'] as $tab => $icon)
                <button type="button" x-on:click="openTab(@js($tab))" x-bind:aria-current="view === @js($tab) @if ($tab === 'home') || view === 'load' @endif ? 'page' : null" data-tab="{{ $tab }}"
                    class="flex min-h-16 flex-col items-center justify-center gap-1 text-sm font-semibold text-ink-muted aria-[current=page]:text-teal-700"><x-icon :name="$icon" :size="24" />{{ __('driver.tabs.'.$tab) }}</button>
            @endforeach
        </div>
    </nav>
</body>
</html>
