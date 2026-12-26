{{-- A page of a company's account: the component is one of App\Livewire\Account. --}}
<x-layouts.site :title="$page->label()" robots="noindex, nofollow" :fab="false">
    <x-account.header :company="$company" :companies="$companies" :page="$page" />
    <x-section padding="none" class="min-h-[60svh] py-s-7">
        <x-container size="wide">
            @if (auth()->user()->phone_e164 === null && $company->type === \App\Enums\OrganizationType::Merchant)
                {{-- They came with Google: requests sent from their phone are theirs once they show that it is. --}}
                <p class="mb-s-5 flex flex-wrap items-center gap-x-s-4 rounded-sm bg-surface-alt px-s-4 py-s-2 text-sm" data-confirm-phone>
                    <span class="flex-1 basis-60">{{ __('register.phone.confirm_text') }}</span>
                    <a href="{{ route('account.phone') }}" class="link inline-flex min-h-11 items-center font-semibold">{{ __('register.phone.confirm') }}</a>
                </p>
            @endif
            @livewire($screen, ['company' => $company, ...$with])
        </x-container>
    </x-section>
</x-layouts.site>
