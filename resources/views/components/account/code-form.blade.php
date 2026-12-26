{{-- The code of a phone: typed here after we sent it, or taken from our chat. For components with App\Livewire\Account\Concerns\AsksForCode. --}}
@props(['chat', 'masked', 'wasSent'])
{{-- Marks around the number keep it left to right inside Arabic text. --}}
@php($hint = __($wasSent ? 'account.code_hint' : 'account.code_chat_hint', ['phone' => "\u{2066}{$masked}\u{2069}"]))
<form wire:submit="verify" novalidate class="flex max-w-md flex-col gap-s-5">
    @if ($chat && ! $wasSent)
        <x-button variant="whatsapp" size="lg" icon="whatsapp" :href="$chat" target="_blank" rel="noopener" :navigate="false" data-chat-code>{{ __('account.code_chat') }}</x-button>
    @endif
    <x-input name="code" wire:model="code" :label="__('account.code')" :hint="$hint" ltr
        inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="text-lg tracking-[.3em]" />
    @error('phone') <p class="text-sm font-medium text-danger" role="alert">{{ $message }}</p> @enderror
    <x-button type="submit" size="lg">{{ __('account.verify') }}</x-button>
    <div class="flex flex-wrap gap-s-5">
        @if ($wasSent)
            <button type="button" wire:click="sendCode" class="link min-h-11 text-sm font-semibold">{{ __('account.resend') }}</button>
            @if ($chat)
                <a href="{{ $chat }}" target="_blank" rel="noopener" class="link inline-flex min-h-11 items-center text-sm font-semibold" data-chat-code>{{ __('account.code_chat') }}</a>
            @endif
        @endif
        <button type="button" wire:click="changePhone" class="link min-h-11 text-sm font-semibold">{{ __('account.change_phone') }}</button>
    </div>
</form>
