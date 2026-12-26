{{--
    Floating WhatsApp button, bottom inline-end, 56px navy circle with the WhatsApp glyph
    (green only in the glyph). Widens to "Chat with sales" on hover and focus. Hidden
    while a dialog (the quote sheet) or the phone menu is open. Prefills a message with the current page.
--}}
@php
    $href = \App\Support\WhatsApp::link(__('ui.whatsapp_message', ['url' => url()->current()]));
    $external = \App\Support\WhatsApp::isConfigured();
@endphp
<a id="whatsapp-fab" x-data="stickyBar" x-on:scroll.window.passive="onScroll()" x-bind:data-hidden="hidden ? 'true' : 'false'" href="{{ $href }}" @if ($external) target="_blank" rel="noopener" @endif data-track="whatsapp_open"
    aria-label="{{ __('ui.whatsapp_fab') }}"
    {{ $attributes->class([
        'group/fab fixed end-s-4 bottom-[max(var(--s-4),env(safe-area-inset-bottom))] z-(--z-fab) inline-flex h-14 items-center overflow-hidden rounded-pill bg-navy-900 text-sand-50 shadow-2 ring-1 ring-navy-700',
        'transition-[background-color,opacity,translate] duration-(--dur-3) ease-out hover:bg-navy-800 sm:end-s-6 sm:bottom-s-6',
        // On phones and tablets it moves away while the visitor reads down, and is back on the way up.
        'max-lg:data-[hidden=true]:pointer-events-none max-lg:data-[hidden=true]:translate-y-24 max-lg:data-[hidden=true]:opacity-0',
        '[html:has(dialog[open],#mobile-menu[data-open=true])_&]:pointer-events-none [html:has(dialog[open],#mobile-menu[data-open=true])_&]:translate-y-4 [html:has(dialog[open],#mobile-menu[data-open=true])_&]:opacity-0',
    ]) }}>
    <span class="inline-flex size-14 shrink-0 items-center justify-center">
        <x-icon name="whatsapp" :size="26" class="text-whatsapp" />
    </span>
    <span class="grid grid-cols-[0fr] transition-[grid-template-columns] duration-(--dur-3) ease-out group-hover/fab:grid-cols-[1fr] group-focus-visible/fab:grid-cols-[1fr]">
        {{-- No padding on the clipping span: padding would stay visible when collapsed. --}}
        <span class="overflow-hidden whitespace-nowrap text-sm font-semibold"><span class="block pe-s-5">{{ __('site.cta.chat_sales') }}</span></span>
    </span>
</a>
