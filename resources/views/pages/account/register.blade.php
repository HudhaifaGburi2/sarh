{{-- /account/register: the kind of account and a way in, then the short form of that kind (ADR 0031). --}}
<x-layouts.site :title="__('register.title')" robots="noindex, nofollow" :overlay="false" :bar="false" :fab="false">
    @if ($user)
        <x-account.door :title="__('register.title')" :lead="__('register.lead_form')" :user="$user" aside="none">
            <livewire:account.register :as="$as" />
        </x-account.door>
    @else
        <x-account.door :title="__('register.title')" :lead="__('register.lead')">
            <livewire:account.sign-in :register="true" :as="$as" />
            <p class="mt-auto border-t border-border pt-s-4 text-ink-muted">{{ __('register.have') }}
                <a href="{{ route('account') }}" class="link inline-flex min-h-11 items-center font-semibold" data-sign-in>{{ __('register.sign_in.title') }}</a></p>
        </x-account.door>
    @endif
</x-layouts.site>
