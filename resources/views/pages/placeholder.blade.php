{{-- A site-map page whose content arrives in a later delivery step. --}}
<x-layouts.site :title="__('site.pages.'.$page.'.title')" :description="__('site.pages.'.$page.'.lead')">
    <x-page-header
        :eyebrow="__('site.pages.'.$page.'.eyebrow')"
        :title="__('site.pages.'.$page.'.title')"
        :lead="__('site.pages.'.$page.'.lead')" />

    <x-section>
        <x-container size="text" class="flex flex-col items-start gap-s-6">
            <x-motif.horizon-rule dot="start" tone="muted" />
            <p class="text-md text-ink-muted">{{ __('site.placeholder.note') }}</p>
            <x-button :href="route('home')" variant="link">{{ __('site.placeholder.back_home') }}</x-button>
        </x-container>
    </x-section>
</x-layouts.site>
