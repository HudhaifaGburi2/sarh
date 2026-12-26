{{-- Office details from Settings › Company, the WhatsApp and email of the sales team, and the office map. --}}
@php
    $site = app(\App\Settings\SiteSettings::class);
    $sales = app(\App\Settings\SalesSettings::class);
    $locale = app()->getLocale();
    $email = $sales->sales_email ?: 'sales@'.config('sarh.domain');
    $phone = $site->publicPhone();
@endphp
<x-section>
    <x-container size="wide" class="grid gap-s-9 lg:grid-cols-2 lg:items-start">
        <div class="flex flex-col gap-s-7">
            @unless ($block->text('title')->isEmpty())
                <x-localized :text="$block->text('title')" as="h2" class="heading text-h2" />
            @endunless
            @unless ($block->text('lead')->isEmpty())
                <x-localized :text="$block->text('lead')" as="p" class="max-w-[46ch] text-lg text-ink-muted" />
            @endunless
            <div class="actions" data-page-actions>
                @if (\App\Support\WhatsApp::isConfigured())
                    <x-button variant="whatsapp" size="lg" :href="\App\Support\WhatsApp::link(__('pages.contact.whatsapp_message'))" data-track="whatsapp_open">{{ __('site.cta.chat_sales') }}</x-button>
                @endif
                <x-button :href="route('quote.create')" variant="secondary" size="lg" data-track="quote_open">{{ __('site.cta.request_quotation') }}</x-button>
            </div>
            <dl class="grid gap-s-5 sm:grid-cols-2">
                <div class="flex flex-col gap-s-1 border-t border-border pt-s-3">
                    <dt class="text-sm text-ink-muted">{{ __('pages.contact.address') }}</dt>
                    <dd class="font-semibold">{{ $site->address($locale) }}</dd>
                </div>
                <div class="flex flex-col gap-s-1 border-t border-border pt-s-3">
                    <dt class="text-sm text-ink-muted">{{ __('pages.contact.hours') }}</dt>
                    <dd class="font-semibold">{{ $site->hours($locale) }}</dd>
                </div>
                <div class="flex flex-col gap-s-1 border-t border-border pt-s-3">
                    <dt class="text-sm text-ink-muted">{{ __('pages.contact.email') }}</dt>
                    <dd class="font-semibold"><a href="mailto:{{ $email }}" class="link inline-flex min-h-11 items-center"><x-ltr>{{ $email }}</x-ltr></a></dd>
                </div>
                @if ($phone)
                    <div class="flex flex-col gap-s-1 border-t border-border pt-s-3">
                        <dt class="text-sm text-ink-muted">{{ __('pages.contact.phone') }}</dt>
                        <dd class="font-semibold"><a href="tel:{{ $phone }}" class="link inline-flex min-h-11 items-center"><x-ltr>{{ \App\Support\Phone::international($phone) }}</x-ltr></a></dd>
                    </div>
                @endif
            </dl>
        </div>
        <x-office-map :latitude="$site->office_latitude" :longitude="$site->office_longitude" :href="$site->mapLink()" :label="$site->address($locale)" />
    </x-container>
</x-section>
