<div data-account>
    @if ($sentTo)
        {{-- Marks around the number keep it left to right inside Arabic text. --}}
        @php($codeHint = __('account.code_hint', ['phone' => "\u{2066}{$masked}\u{2069}"]))
        <form wire:submit="verify" novalidate class="flex max-w-md flex-col gap-s-5">
            <x-input name="code" wire:model="code" :label="__('account.code')" :hint="$codeHint" ltr
                inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="text-lg tracking-[.3em]" />
            @error('phone') <p class="text-sm font-medium text-danger" role="alert">{{ $message }}</p> @enderror
            <x-button type="submit" size="lg">{{ __('account.verify') }}</x-button>
            <div class="flex flex-wrap gap-s-5">
                <button type="button" wire:click="sendCode" class="link min-h-11 text-sm font-semibold">{{ __('account.resend') }}</button>
                <button type="button" wire:click="changePhone" class="link min-h-11 text-sm font-semibold">{{ __('account.change_phone') }}</button>
            </div>
        </form>
    @else
        <form wire:submit="sendCode" novalidate class="flex max-w-md flex-col gap-s-5">
            <x-phone-input name="phone" wire:model="phone" :label="__('account.phone')" :hint="__('account.phone_hint')" />
            <x-button type="submit" size="lg" icon="whatsapp">{{ __('account.send') }}</x-button>
        </form>
    @endif
</div>
