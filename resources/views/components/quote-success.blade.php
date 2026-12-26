{{--
    After a quotation request: its number, a short summary, "Open WhatsApp" (the message is
    ready there; also the way in when the browser blocked the window) and "Continue browsing".
--}}
@props(['reference', 'whatsappUrl' => null, 'toBot' => false, 'sheet' => false, 'product' => null, 'quantity' => null, 'destination' => null, 'country' => null])
@php
    $rows = array_filter([
        __('quote.mail.fields.product') => $product,
        __('quote.mail.fields.quantity') => filled($quantity) ? rtrim(rtrim(number_format((float) $quantity, 2), '0'), '.').' '.__('ui.units.mt') : null,
        __('quote.mail.fields.destination') => trim(($destination ?? '').(filled($country) ? ' · '.\App\Support\Countries::name($country) : ''), ' ·'),
    ]);
@endphp
<div class="flex flex-col items-start gap-s-5" data-quote-success>
    <span class="inline-flex size-14 items-center justify-center rounded-pill bg-teal-100 text-teal-700" aria-hidden="true">
        <x-icon name="circle-check" :size="32" />
    </span>
    <h3 id="quote-success-title" tabindex="-1" class="heading text-h3 outline-none">{{ __('quote.success.title') }}</h3>

    <div class="w-full rounded-md border border-border bg-surface-alt p-s-5">
        <p class="text-xs text-ink-muted">{{ __('quote.success.reference') }}</p>
        <p class="text-h4 font-semibold"><bdi dir="ltr" data-quote-reference>{{ $reference }}</bdi></p>
        @if ($rows)
            <dl class="mt-s-4 flex flex-col divide-y divide-border text-sm">
                @foreach ($rows as $label => $value)
                    <div class="flex items-baseline justify-between gap-s-4 py-s-2">
                        <dt class="text-ink-muted">{{ $label }}</dt>
                        <dd class="text-end font-semibold">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </div>

    <p class="text-ink-muted">{{ $whatsappUrl ? __($toBot ? 'quote.success.bot_text' : 'quote.success.whatsapp_text') : __('quote.success.no_whatsapp_text') }}</p>

    <div class="flex w-full flex-col gap-s-3 @md:flex-row">
        @if ($whatsappUrl)
            <x-button variant="whatsapp" size="lg" icon="whatsapp" :href="$whatsappUrl" target="_blank" rel="noopener" :navigate="false"
                x-on:click="opened()" data-quote-whatsapp data-track="whatsapp_open" data-track-from="quote" class="@md:flex-1">{{ __('quote.success.open_whatsapp') }}</x-button>
        @endif
        @if ($sheet)
            <x-button variant="ghost" size="lg" data-close class="@md:flex-1">{{ __('quote.success.continue') }}</x-button>
        @else
            <x-button variant="ghost" size="lg" :href="route('products.index')" class="@md:flex-1">{{ __('quote.success.continue') }}</x-button>
        @endif
    </div>
    @if (\App\Http\Controllers\AccountController::isOpen())
        <a href="{{ route('account') }}" class="link text-sm font-semibold" data-quote-follow>{{ __('account.follow') }}</a>
    @endif
    <button type="button" wire:click="startOver" class="link text-sm font-semibold">{{ __('quote.success.another') }}</button>
</div>
