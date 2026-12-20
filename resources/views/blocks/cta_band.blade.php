<x-cta-band :title="$block->string('title') ?? __('pages.cta.title')" :text="$block->string('text')">
    <x-button :href="route('quote.create')" size="lg" data-track="quote_open">{{ __('site.cta.request_quotation') }}</x-button>
    <x-button variant="whatsapp" size="lg" :href="\App\Support\WhatsApp::link()" data-track="whatsapp_open">{{ __('site.cta.chat_sales') }}</x-button>
</x-cta-band>
