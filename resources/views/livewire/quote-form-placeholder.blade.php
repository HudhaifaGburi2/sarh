{{-- Shown in the quote sheet while the form loads (it loads the first time the sheet opens). --}}
<div class="flex flex-col gap-s-5" aria-busy="true">
    <span class="sr-only" role="status">{{ __('quote.sheet.loading') }}</span>
    <x-skeleton class="h-28 w-full" />
    <x-skeleton :lines="1" class="w-1/3" />
    @for ($i = 0; $i < 4; $i++)
        <div class="flex flex-col gap-s-2">
            <x-skeleton :lines="1" class="w-1/4" />
            <x-skeleton class="h-12 w-full rounded-sm" />
        </div>
    @endfor
</div>
