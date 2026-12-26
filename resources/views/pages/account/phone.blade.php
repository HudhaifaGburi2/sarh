{{-- /account/phone: after Google, the phone (App\Livewire\Account\GivePhone). --}}
@php($given = $user->given_phone_e164 !== null)
<x-layouts.site :title="__('register.phone.title')" robots="noindex, nofollow" :overlay="false" :bar="false" :fab="false">
    <x-account.door :title="$given ? __('register.phone.confirm_title') : __('register.phone.title')" :lead="$given ? __('register.phone.confirm_text') : __('register.phone.text')" :user="$user" aside="none">
        <livewire:account.give-phone />
    </x-account.door>
</x-layouts.site>
