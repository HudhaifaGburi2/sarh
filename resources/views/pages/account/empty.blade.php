{{-- /account for a phone that belongs to no company (yet). --}}
@php($driver = $user->driver()->exists() && config('sarh.features.driver_app'))
<x-layouts.site :title="__('partners.title')" robots="noindex, nofollow">
    <x-page-header :title="__('partners.title')">
        <form method="post" action="{{ route('account.sign-out') }}">
            @csrf
            <x-button type="submit" variant="ghost" size="sm" data-sign-out>{{ __('account.sign_out') }}</x-button>
        </form>
    </x-page-header>
    <x-section>
        <x-container size="wide" data-account-empty>
            @if ($driver)
                <x-empty-state icon="truck" :title="__('partners.empty.driver_title')" :text="__('partners.empty.driver_text')">
                    <x-button :href="route('driver.app', app()->getLocale() === 'ar' ? null : 'en')" :navigate="false">{{ __('partners.empty.driver_open') }}</x-button>
                </x-empty-state>
            @else
                <x-empty-state icon="file-text" :title="__('partners.empty.title')" :text="__('partners.empty.text')">
                    <x-button :href="route('quote.create')">{{ __('site.cta.request_quotation') }}</x-button>
                    <x-button variant="whatsapp" :href="\App\Support\WhatsApp::link()">{{ __('site.cta.chat_sales') }}</x-button>
                </x-empty-state>
            @endif
        </x-container>
    </x-section>
</x-layouts.site>
