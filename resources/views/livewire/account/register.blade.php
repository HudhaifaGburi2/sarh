{{-- The kind of account, then its few questions (ADR 0031). While staff check it: what was sent, and a way to correct it. --}}
@php
    $isFactory = $chosen === \App\Partners\AccountKind::Factory;
    $status = $this->company?->status;
    $asks = $chosen?->company() && ($this->company === null || $editing);
@endphp
<div data-register-form class="flex flex-col gap-s-6">
    @if (! $editing)
        <x-select name="kind" wire:model.live="kind" :label="__('register.kind')" :options="$kinds" :placeholder="__('register.kind_choose')" required field-class="max-w-md" />
    @endif

    @if ($chosen === \App\Partners\AccountKind::Driver)
        <div class="flex max-w-md flex-col items-start gap-s-4 rounded-sm bg-surface-alt p-s-4" data-driver-choice>
            <p>{{ $chosen->text() }}</p>
            <x-button :href="route('driver.app', app()->getLocale() === 'ar' ? null : 'en')" :navigate="false">{{ __('register.who.driver_open') }}</x-button>
        </div>
    @elseif ($asks)
        <form wire:key="form-{{ $kind }}" x-data="firstMistake" x-on:submit.prevent="send()" novalidate class="flex flex-col gap-s-6">
            <div class="grid gap-s-5 tablet:grid-cols-2">
                <x-input name="name" wire:model="name" :label="__('register.fields.name.'.$kind)" required maxlength="160" autocomplete="organization" />
                <x-input name="person" wire:model="person" :label="__('register.fields.person')" required maxlength="120" autocomplete="name" />
                @if (! $isFactory)
                    <x-select name="country" wire:model="country" :label="__('register.fields.country')" :options="$countries" required />
                @endif
                @if ($chosen === \App\Partners\AccountKind::Carrier)
                    <x-input name="fleetSize" wire:model="fleetSize" :label="__('register.fields.fleet')" optional inputmode="numeric" maxlength="6" />
                @elseif ($chosen === \App\Partners\AccountKind::Broker)
                    <x-input name="licenceNo" wire:model="licenceNo" :label="__('register.fields.licence')" optional maxlength="60" />
                @endif
            </div>

            @if ($isFactory)
                <x-choice-chips name="supplies" id="f-supplies" wire:model="supplies" multiple :legend="__('register.fields.supplies')" required
                    :error="$errors->first('supplies')" :options="$products->map(fn (string $name) => ['label' => $name])->all()" />
                <x-input name="other" wire:model="other" :label="__('register.fields.other')" :hint="__('register.fields.other_hint')" optional maxlength="300" />
                <div class="grid gap-s-5 tablet:grid-cols-2">
                    <x-select name="governorate" wire:model="governorate" :label="__('register.fields.governorate')" :options="$governorates" required />
                    <x-input name="city" wire:model="city" :label="__('register.fields.city')" optional maxlength="80" />
                </div>

                <fieldset x-data="herePlace" class="flex flex-col gap-s-3 rounded-sm bg-surface-alt p-s-4" data-place>
                    <legend class="contents"><span class="text-sm font-semibold">{{ __('register.fields.place') }} <span class="font-normal text-ink-muted">({{ __('ui.optional') }})</span></span></legend>
                    <p class="text-sm text-ink-muted">{{ __('register.fields.place_text') }}</p>
                    @if ($latitude !== null)
                        <p class="flex flex-wrap items-center gap-x-s-4" data-pinned>
                            <span class="inline-flex items-center gap-s-2 font-semibold text-success-ink"><x-icon name="circle-check" :size="20" />{{ __('register.fields.pinned') }}</span>
                            <a href="https://www.google.com/maps/search/?api=1&query={{ $latitude }},{{ $longitude }}" target="_blank" rel="noopener" class="link inline-flex min-h-11 items-center text-sm font-semibold">{{ __('register.fields.open_map') }}</a>
                            <button type="button" wire:click="forgetPlace" class="link min-h-11 text-sm font-semibold">{{ __('register.fields.remove') }}</button>
                        </p>
                    @else
                        <button type="button" x-show="canFind" x-on:click="find()" x-bind:disabled="finding" data-here
                            class="inline-flex min-h-12 items-center justify-center gap-s-2 self-start rounded-sm border-[1.5px] border-navy-900 bg-surface px-s-4 py-s-2 text-sm font-semibold hover:bg-bg disabled:opacity-60 max-sm:w-full">
                            <x-icon name="locate-fixed" :size="20" class="shrink-0" />
                            <span x-show="!finding">{{ __('register.fields.here') }}</span>
                            <span x-show="finding" x-cloak>{{ __('register.fields.finding') }}</span>
                        </button>
                        <p x-show="denied" x-cloak role="alert" class="text-xs font-medium text-danger">{{ __('register.errors.denied') }}</p>
                        <x-input name="mapLink" wire:model.live.blur="mapLink" type="text" inputmode="url" :label="__('register.fields.link')" ltr maxlength="2000" autocomplete="off" placeholder="https://maps.app.goo.gl/…" />
                    @endif
                    @error('latitude') <p class="text-xs font-medium text-danger" role="alert">{{ $message }}</p> @enderror
                </fieldset>

                <details class="group rounded-sm border border-border" wire:ignore.self data-more @if ($editing && ($trucksPerDay !== '' || $bodies !== [] || $hours !== '')) open @endif>
                    <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-s-4 px-s-4 py-s-3 [&::-webkit-details-marker]:hidden">
                        <span class="flex flex-col"><span class="font-semibold">{{ __('register.fields.more') }} <span class="text-sm font-normal text-ink-muted">({{ __('ui.optional') }})</span></span><span class="text-sm text-ink-muted">{{ __('register.fields.more_text') }}</span></span>
                        <x-icon name="chevron-down" :size="20" class="shrink-0 transition-transform duration-(--dur-2) group-open:rotate-180" />
                    </summary>
                    <div class="flex flex-col gap-s-5 border-t border-border p-s-4">
                        <x-input name="trucksPerDay" wire:model="trucksPerDay" :label="__('register.fields.trucks')" inputmode="numeric" maxlength="6" field-class="max-w-60" />
                        <x-choice-chips name="bodies" id="f-bodies" wire:model="bodies" multiple :legend="__('register.fields.bodies')" :options="array_map(fn (string $label) => ['label' => $label], $truckBodies)" />
                        <x-input name="hours" wire:model="hours" :label="__('register.fields.hours')" :hint="__('register.fields.hours_hint')" maxlength="120" />
                    </div>
                </details>
            @endif

            <div class="flex flex-col gap-s-3">
                <x-checkbox name="consent" wire:model="consent" :label="__($isFactory ? 'register.fields.consent_factory' : 'register.fields.consent')" required />
                <div class="flex flex-wrap items-center gap-s-4">
                    <x-button type="submit" size="lg" wire:loading.attr="disabled" wire:target="submit" class="max-sm:w-full">{{ __($editing ? 'register.save' : 'register.send') }}</x-button>
                    @if ($editing)
                        <button type="button" wire:click="$set('editing', false)" class="link min-h-11 text-sm font-semibold">{{ __('register.cancel') }}</button>
                    @endif
                    <a href="{{ route('legal.privacy') }}" target="_blank" class="link inline-flex min-h-11 items-center text-sm">{{ __('register.fields.privacy') }}</a>
                </div>
            </div>
        </form>
    @elseif ($status === \App\Enums\OrganizationStatus::Pending)
        @php($site = $this->company->sites->first())
        <section class="flex flex-col gap-s-5" data-waiting>
            <div class="flex items-start gap-s-4">
                <span class="inline-flex size-12 shrink-0 items-center justify-center rounded-pill bg-amber-100 text-warning-ink"><x-icon name="clock" :size="24" /></span>
                <div class="flex flex-col gap-s-1">
                    <x-heading :level="2" class="text-h4!">{{ __('register.waiting.title') }}</x-heading>
                    <p class="text-ink-muted">{{ __('register.waiting.text', ['phone' => "\u{2066}".\App\Support\Phone::international((string) $this->company->contact_phone_e164)."\u{2069}"]) }}</p>
                </div>
            </div>
            <dl class="grid gap-x-s-5 gap-y-s-3 rounded-sm bg-surface-alt p-s-4 text-sm tablet:grid-cols-[auto_1fr]">
                @foreach (array_filter([
                    __('register.fields.name.'.$kind) => $this->company->name,
                    __('register.fields.person') => $this->company->contact_name,
                    __('register.fields.country') => $isFactory ? null : ($countries[$this->company->country_iso3] ?? null),
                    __('register.fields.fleet') => $this->company->fleet_size,
                    __('register.fields.licence') => $this->company->licence_no,
                    __('register.fields.supplies') => $site ? implode('، ', [...$products->only(\App\Partners\Supplies::of($site))->all(), ...array_filter([$site->other_products])]) : null,
                    __('register.fields.governorate') => $site?->governorate ? implode(' · ', array_unique([$site->governorate->getLabel(), (string) $site->city])) : null,
                    __('register.fields.place') => $site ? ($site->mapUrl() ? __('register.fields.pinned') : __('register.waiting.no_place')) : null,
                    __('register.fields.more') => $site?->trucks_per_day ? __('register.waiting.loading', ['count' => $site->trucks_per_day]) : null,
                    __('register.fields.hours') => $site?->loading_hours,
                ]) as $label => $value)
                    <dt class="text-ink-muted">{{ $label }}</dt>
                    <dd class="font-semibold wrap-anywhere max-tablet:-mt-s-2"><bdi>{{ $value }}</bdi></dd>
                @endforeach
            </dl>
            <div class="flex flex-wrap gap-s-3">
                <x-button variant="ghost" wire:click="edit" data-edit>{{ __('register.waiting.edit') }}</x-button>
                @if ($chosen === \App\Partners\AccountKind::Merchant)
                    <x-button :href="route('account')" :navigate="false">{{ __('register.approved.open') }}</x-button>
                @endif
            </div>
        </section>
    @elseif ($status === \App\Enums\OrganizationStatus::Approved)
        <section class="flex flex-col items-start gap-s-4" data-approved>
            <x-heading :level="2" class="text-h4!">{{ __('register.approved.title') }}</x-heading>
            <x-button :href="route('account.page', [$this->company, \App\Partners\PartnerPage::of($this->company->type)[0]->value])" :navigate="false">{{ __('register.approved.open') }}</x-button>
        </section>
    @elseif ($status !== null)
        <section class="flex flex-col items-start gap-s-4" data-suspended>
            <x-heading :level="2" class="text-h4!">{{ __('register.suspended.title') }}</x-heading>
            <p class="text-ink-muted">{{ __('register.suspended.text') }}</p>
            <x-button variant="whatsapp" :href="\App\Support\WhatsApp::link()">{{ __('site.cta.chat_sales') }}</x-button>
        </section>
    @endif
</div>
