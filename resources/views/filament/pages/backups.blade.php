{{-- Admin › Settings › Backups (App\Filament\Pages\Backups). --}}
<x-filament-panels::page>
    @if ($this->onlyOnThisServer())
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="warning" id="backups-local-only">
            <x-slot name="heading">{{ __('admin.backups.local_only_title') }}</x-slot>
            {{ __('admin.backups.local_only') }}
        </x-filament::section>
    @endif

    {{ $this->table }}

    <p class="text-sm" style="color: var(--gray-500)">{{ __('admin.backups.schedule') }}</p>
</x-filament-panels::page>
