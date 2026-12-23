{{-- How the driver wants to be paid (ADR 0014). Who drives for a company does not see it: the company is paid. --}}
@php($methods = \App\Enums\PaymentMethod::cases())
<template x-if="me.pay">
    <div class="{{ $card }}" data-pay-method>
        <h2 class="text-lg font-semibold">{{ __('driver.pay.how.title') }}</h2>
        <div x-show="!payForm" class="flex items-center justify-between gap-s-4">
            <p class="min-w-0 text-md">
                <span x-show="!me.pay.method" class="text-ink-muted">{{ __('driver.pay.how.none') }}</span>
                <span class="block font-semibold" x-text="me.pay.label" data-chosen-method></span>
                <bdi dir="auto" class="block break-words text-ink-muted" x-show="me.pay.account" x-text="me.pay.account"></bdi>
            </p>
            <button type="button" x-on:click="editPay()" data-edit-pay
                class="min-h-12 shrink-0 rounded-sm border-[1.5px] border-border bg-surface px-s-5 text-md font-semibold active:bg-surface-alt" x-text="me.pay.method ? @js(__('driver.pay.how.change')) : @js(__('driver.choose'))"></button>
        </div>
        <template x-if="payForm">
            <form x-on:submit.prevent="savePay()" novalidate class="flex flex-col gap-s-5">
                <fieldset class="grid grid-cols-2 gap-s-3">
                    <legend class="sr-only">{{ __('driver.pay.how.title') }}</legend>
                    @foreach ($methods as $method)
                        <label class="flex min-h-14 cursor-pointer items-center gap-s-3 rounded-sm border-[1.5px] border-border px-s-4 text-md has-checked:border-teal-600 has-checked:bg-teal-100 has-checked:font-semibold">
                            <input type="radio" name="pay-method" value="{{ $method->value }}" x-model="payForm.method" x-on:change="payForm.account = ''; errors = {}" class="size-5 shrink-0 accent-teal-600">{{ $method->getLabel() }}
                        </label>
                    @endforeach
                </fieldset>
                <p class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.method"></p>
                @foreach ($methods as $method)
                    @continue($method === \App\Enums\PaymentMethod::Cash)
                    <template x-if="payForm.method === '{{ $method->value }}'">
                        <div class="flex flex-col gap-s-2">
                            <label for="d-pay-account" class="text-md font-semibold">{{ __("driver.pay.how.account.{$method->value}") }}</label>
                            <input id="d-pay-account" type="text" x-model="payForm.account" x-on:input="delete errors.account" autocomplete="off" aria-describedby="d-pay-account-hint d-pay-account-error" x-bind:aria-invalid="!!errors.account"
                                @if ($method->isNumbered()) dir="ltr" @endif @if ($method === \App\Enums\PaymentMethod::Card) inputmode="numeric" @endif @class(['control h-14 text-md', 'rtl:text-right' => $method->isNumbered()])>
                            <p id="d-pay-account-hint" class="text-sm text-ink-muted empty:hidden" x-text="me.pay.method === payForm.method && me.pay.account ? @js(__('driver.saved_number')).replace(':value', '\u2068' + me.pay.account + '\u2069') : ''"></p>
                            <p id="d-pay-account-error" class="text-sm font-semibold text-danger empty:hidden" aria-live="polite" x-text="errors.account"></p>
                        </div>
                    </template>
                @endforeach
                <div class="grid grid-cols-2 gap-s-3">
                    <x-driver.button type="submit" data-save-pay>{{ __('driver.save') }}</x-driver.button>
                    <x-driver.button variant="ghost" x-on:click="payForm = null">{{ __('driver.back') }}</x-driver.button>
                </div>
            </form>
        </template>
    </div>
</template>
