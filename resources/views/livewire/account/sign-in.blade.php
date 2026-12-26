{{-- Google first, a code on WhatsApp second (ADR 0031). When registering, the kind of account comes before both. --}}
<div data-account class="flex flex-col gap-s-5">
    @if ($sentTo)
        <x-account.code-form :chat="$chat" :masked="$masked" :was-sent="$wasSent" />
    @else
        @if ($register)
            <x-select name="kind" wire:model.live="kind" :label="__('register.kind')" :options="$kinds" :placeholder="__('register.kind_choose')" required field-class="max-w-md" />
        @endif
        @if ($register && $chosen === \App\Partners\AccountKind::Driver)
            <div class="flex max-w-md flex-col items-start gap-s-4 rounded-sm bg-surface-alt p-s-4" data-driver-choice>
                <p>{{ $chosen->text() }}</p>
                <x-button :href="route('driver.app', app()->getLocale() === 'ar' ? null : 'en')" :navigate="false">{{ __('register.who.driver_open') }}</x-button>
            </div>
        @else
            @foreach ($providers as $provider)
                <button type="button" wire:click="signInWith('{{ $provider->value }}')" data-sso="{{ $provider->value }}"
                    class="inline-flex h-14 w-full max-w-md items-center justify-center gap-s-3 rounded-sm border-[1.5px] border-navy-300 bg-white px-s-5 text-md font-semibold text-navy-900 max-[359px]:px-s-2 max-[359px]:text-base transition-colors duration-(--dur-2) hover:border-navy-900 hover:bg-surface-alt">
                    <img src="{{ asset("images/{$provider->value}.svg") }}" alt="" width="22" height="22">
                    <span>{{ __("register.sign_in.{$provider->value}") }}</span>
                </button>
            @endforeach
            @if ($hasCode)
                @if ($providers !== [])
                    <p class="flex max-w-md items-center gap-s-3 text-sm text-ink-muted before:h-px before:flex-1 before:bg-border after:h-px after:flex-1 after:bg-border">{{ __('register.sign_in.or') }}</p>
                @endif
                <form wire:submit="sendCode" novalidate class="flex max-w-md flex-col gap-s-4">
                    <x-phone-input name="phone" wire:model="phone" :label="__('account.phone')" :hint="__('account.phone_hint')" />
                    <x-button type="submit" size="lg" :variant="$providers === [] ? 'primary' : 'ghost'" icon="whatsapp" class="max-[359px]:px-s-2! max-[359px]:text-sm!">{{ __('account.send') }}</x-button>
                </form>
            @endif
        @endif
    @endif
</div>
