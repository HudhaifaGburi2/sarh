{{--
    Phones and tablets: the way to the products, WhatsApp and a quotation, always under the thumb. It takes the place of
    the floating button, which covered the text. It steps aside while the page itself shows the same buttons
    ([data-page-actions]: the hero, the closing band) and while the menu or a dialog is open.
    waits: start hidden, for a page that opens with those buttons.
--}}
@props(['waits' => false])
@php $external = \App\Support\WhatsApp::isConfigured(); @endphp
<div class="h-16 bg-navy-900 pb-[env(safe-area-inset-bottom)] box-content lg:hidden" aria-hidden="true"></div>
<nav aria-label="{{ __('site.quick_actions') }}" x-data="thumbBar" data-thumb-bar
    data-hidden="{{ $waits ? 'true' : 'false' }}" x-bind:data-hidden="hidden ? 'true' : 'false'"
    class="bottom-bar theme-dark fixed inset-x-0 bottom-0 z-(--z-sticky) border-t border-navy-700 bg-navy-900 pb-[env(safe-area-inset-bottom)] text-ink lg:hidden">
    <x-container class="flex h-16 items-center gap-s-2">
        <a href="{{ route('products.index') }}" wire:navigate.hover class="thumb-link" @if (request()->routeIs('products.*')) aria-current="page" @endif>
            <x-icon name="package" :size="22" />
            {{ __('site.nav.products') }}
        </a>
        <a href="{{ \App\Support\WhatsApp::link(__('ui.whatsapp_message', ['url' => url()->current()])) }}" class="thumb-link" data-track="whatsapp_open"
            @if ($external) target="_blank" rel="noopener" @endif>
            <x-icon name="whatsapp" :size="22" class="text-whatsapp" />
            {{ __('site.cta.whatsapp') }}
        </a>
        <x-button :href="route('quote.create')" class="ms-s-1 min-w-0 flex-1 px-s-3! sm:ms-s-2" data-track="quote_open">{{ __('site.cta.request_quotation') }}</x-button>
    </x-container>
</nav>
