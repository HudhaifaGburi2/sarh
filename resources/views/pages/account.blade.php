{{-- /account: a merchant's quotation requests, behind the phone sign-in (App\Livewire\MerchantRequests). --}}
<x-layouts.site :title="__('account.title')" robots="noindex, nofollow">
    <x-page-header :title="__('account.title')" :lead="__('account.lead')" />
    <x-section>
        <x-container size="wide">
            <livewire:merchant-requests />
        </x-container>
    </x-section>
</x-layouts.site>
