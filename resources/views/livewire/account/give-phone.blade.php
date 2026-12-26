<div data-give-phone class="flex flex-col gap-s-5">
    @if ($sentTo)
        <p class="max-w-md rounded-sm bg-surface-alt p-s-4 text-sm">{{ __('register.phone.known') }}</p>
        <x-account.code-form :chat="$chat" :masked="$masked" :was-sent="$wasSent" />
    @else
        <form wire:submit="save" novalidate class="flex max-w-md flex-col gap-s-4">
            <x-phone-input name="phone" wire:model="phone" :label="__('account.phone')" :hint="__('register.phone.hint')" required />
            <x-button type="submit" size="lg">{{ $confirming ? __('register.phone.confirm') : __('register.phone.save') }}</x-button>
        </form>
    @endif
</div>
