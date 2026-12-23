{{-- A page of a company's account: the component is one of App\Livewire\Account. --}}
<x-layouts.site :title="$page->label()" robots="noindex, nofollow" :fab="false">
    <x-account.header :company="$company" :companies="$companies" :page="$page" />
    <x-section padding="none" class="min-h-[60svh] py-s-7">
        <x-container size="wide">
            @livewire($screen, ['company' => $company, ...$with])
        </x-container>
    </x-section>
</x-layouts.site>
