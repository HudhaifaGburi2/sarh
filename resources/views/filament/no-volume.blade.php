{{-- On every admin page while storage/app is not a volume (App\Support\StorageVolume). --}}
<x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger" id="no-volume" role="alert" style="margin-block: 1.5rem">
    <x-slot name="heading">{{ __('admin.no_volume.title') }}</x-slot>
    {{ __('admin.no_volume.text') }}
</x-filament::section>
