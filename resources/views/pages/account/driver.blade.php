{{-- /account for a driver who works for no company: their trips are in the driver app. --}}
<x-layouts.site :title="__('site.nav.client_login')" robots="noindex, nofollow" :overlay="false" :bar="false" :fab="false">
    <x-account.door :title="__('partners.empty.driver_title')" :lead="__('partners.empty.driver_text')" :user="$user" aside="none">
        <div class="flex flex-wrap gap-s-3">
            <x-button :href="route('driver.app', app()->getLocale() === 'ar' ? null : 'en')" :navigate="false">{{ __('partners.empty.driver_open') }}</x-button>
            <x-button variant="ghost" :href="route('account.register')" :navigate="false">{{ __('register.sign_in.register') }}</x-button>
        </div>
    </x-account.door>
</x-layouts.site>
