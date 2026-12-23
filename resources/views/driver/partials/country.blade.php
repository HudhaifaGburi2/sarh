{{-- Where the driver and the truck are from: saved at a tap, because the rows we ask for follow from it (App\Drivers\HomeCountry). --}}
<div class="flex flex-col gap-s-3" role="group" aria-label="{{ __('driver.country') }}" data-from>
    <p class="text-md font-semibold" aria-hidden="true">{{ __('driver.country') }}</p>
    <div class="grid grid-cols-2 gap-s-3">
        @foreach (\App\Drivers\HomeCountry::ALL as $code)
            <button type="button" x-on:click="saveCountry('{{ $code }}')" x-bind:aria-pressed="me.country === '{{ $code }}'" x-bind:disabled="busy" data-from-country="{{ $code }}"
                class="min-h-14 rounded-sm border-[1.5px] border-border bg-surface px-s-4 text-md aria-pressed:border-teal-600 aria-pressed:bg-teal-100 aria-pressed:font-semibold">{{ \App\Support\Countries::name($code) }}</button>
        @endforeach
    </div>
</div>
