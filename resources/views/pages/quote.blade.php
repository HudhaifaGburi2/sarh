{{-- /quote: the request form in a page (links opened in a new tab or shared), with what happens next. --}}
<x-layouts.site :title="__('quote.page.title')" :description="__('quote.page.lead')" robots="noindex, follow" :bar="false" fab-class="max-lg:hidden">
    <x-page-header :eyebrow="__('quote.page.eyebrow')" :title="__('quote.page.title')" :lead="__('quote.page.lead')" />

    <x-section>
        <x-container size="wide" class="grid grid-cols-1 gap-s-9 lg:grid-cols-12">
            <div class="lg:col-span-7">
                <livewire:quote-form :product="$product" :photo="$photo" :category="$category" :choice="$choice" :packing="$packing" />
            </div>

            <aside class="flex flex-col gap-s-6 lg:col-span-4 lg:col-start-9" aria-labelledby="quote-next-title">
                <h2 id="quote-next-title" class="heading heading-sub text-h4">{{ __('quote.page.next_title') }}</h2>
                <ol class="flex flex-col gap-s-5">
                    @foreach (__('quote.page.steps') as $step)
                        <li class="flex gap-s-4">
                            <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-pill border-[1.5px] border-teal-600 text-sm font-semibold text-teal-700" aria-hidden="true">{{ $loop->iteration }}</span>
                            <span class="flex flex-col gap-s-1">
                                <span class="font-semibold">{{ $step['title'] }}</span>
                                <span class="text-sm text-ink-muted">{{ $step['text'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
                <x-motif.horizon-rule dot="start" tone="muted" />
                <div class="flex flex-col items-start gap-s-3">
                    <p class="font-semibold">{{ __('quote.page.direct') }}</p>
                    <x-button variant="secondary" icon="whatsapp" :href="\App\Support\WhatsApp::link(__('ui.whatsapp_message', ['url' => url()->current()]))"
                        :navigate="false" :target="\App\Support\WhatsApp::isConfigured() ? '_blank' : null">{{ __('site.cta.chat_sales') }}</x-button>
                </div>
            </aside>
        </x-container>
    </x-section>
</x-layouts.site>
