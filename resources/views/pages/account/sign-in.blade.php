{{-- /account before signing in (App\Livewire\Account\SignIn). --}}
<x-layouts.site :title="__('partners.title')" robots="noindex, nofollow">
    <x-page-header :title="__('partners.title')" :lead="__('partners.lead')" />
    <x-section>
        <x-container size="wide">
            <livewire:account.sign-in />
        </x-container>
    </x-section>
</x-layouts.site>
