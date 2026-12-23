{{-- Admin: the papers of a customs file. Inline styles only: the admin uses Filament's compiled CSS. --}}
@php
    use App\Customs\Pack;

    $clearance = $getRecord();
    $pack = new Pack($clearance);
    $driver = $clearance->shipment->driver;
    $maySee = $driver !== null && auth()->user()->can('viewPrivate', $driver);
    $mayChange = auth()->user()->can('update', $clearance);
@endphp
<div style="display: grid; gap: 1rem;" data-pack="{{ $pack->count() }}">
    <p style="font-size: .875rem;">{{ $pack->missing()->isEmpty() ? __('customs.pack.complete') : trans_choice('customs.pack.missing', $pack->missing()->count()) }}</p>
    <ul style="display: grid; margin: 0; padding: 0; list-style: none;">
        @foreach ($pack->items as $item)
            <li data-item="{{ $item->key() }}" data-there="{{ $item->isThere() ? 'yes' : 'no' }}" style="display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: center; justify-content: space-between; padding: .625rem 0; border-top: 1px solid var(--gray-200); font-size: .875rem;">
                <span style="display: grid; gap: .125rem;">
                    <span style="font-weight: 500;">{{ $item->kind->label() }}@if ($item->number) · <bdi dir="ltr">{{ $item->number }}</bdi>@endif</span>
                    <span style="font-size: .75rem; opacity: .75;">{{ __('customs.from.'.$item->from) }}</span>
                </span>
                <span style="display: flex; flex-wrap: wrap; gap: .5rem; align-items: center;">
                    @if ($item->isMissing())
                        <x-filament::badge color="danger">{{ __('customs.sheet.missing') }}</x-filament::badge>
                    @elseif (! $item->isThere())
                        <span style="opacity: .75;">{{ __('customs.sheet.missing') }}</span>
                    @elseif ($item->files === [])
                        <x-filament::badge color="success">{{ __('customs.pack.known') }}</x-filament::badge>
                    @elseif ($item->paper)
                        <a href="{{ route('filament.admin.customs-paper', $item->paper) }}" target="_blank" rel="noopener" data-open style="text-decoration: underline; font-weight: 600;">{{ __('customs.pack.open') }}</a>
                        @if ($mayChange)
                            <x-filament::icon-button icon="heroicon-o-trash" color="gray" size="sm" :label="__('customs.actions.remove')" wire:click="mountAction('remove', { paper: {{ $item->paper->id }} })" data-remove />
                        @endif
                    @elseif ($item->from === 'trip')
                        <a href="{{ route('filament.admin.shipment-paper', $clearance->shipment->paper(\App\Enums\ShipmentPaperKind::Certificate)) }}" target="_blank" rel="noopener" style="text-decoration: underline; font-weight: 600;">{{ __('customs.pack.open') }}</a>
                    @elseif ($maySee)
                        @foreach ($item->kind->driverDocuments() as $document)
                            @if ($driver->document($document))
                                <a href="{{ route('filament.admin.driver-document', [$driver, $document->value]) }}" target="_blank" rel="noopener" style="text-decoration: underline; font-weight: 600;">{{ __('customs.pack.open') }}@if (count($item->files) > 1) {{ $loop->iteration }}@endif</a>
                            @endif
                        @endforeach
                    @else
                        <x-filament::badge color="success">{{ __('customs.sheet.there') }}</x-filament::badge>
                    @endif
                </span>
            </li>
        @endforeach
    </ul>
</div>
