{{-- /account before signing in (App\Livewire\Account\SignIn). --}}
<x-layouts.site :title="__('site.nav.client_login')" robots="noindex, nofollow" :overlay="false" :bar="false" :fab="false">
    <x-account.door :title="__('register.sign_in.title')" :lead="__('register.sign_in.lead')">
        @if ($problem = session('account.error'))
            <p class="rounded-sm bg-danger/10 p-s-3 text-sm font-medium text-danger" role="alert" data-sso-error>{{ $problem }}</p>
        @endif
        <livewire:account.sign-in />
        <div class="mt-auto flex flex-wrap items-center gap-x-s-3 gap-y-s-2 border-t border-border pt-s-4">
            <span class="text-ink-muted">{{ __('register.sign_in.new') }}</span>
            <x-button variant="ghost" :href="route('account.register')" :navigate="false" data-register>{{ __('register.sign_in.register') }}</x-button>
        </div>
    </x-account.door>
</x-layouts.site>
