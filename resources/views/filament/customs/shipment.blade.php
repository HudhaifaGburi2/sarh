{{-- Admin: the customs files of a shipment, on its page. --}}
@php
    use App\Filament\Resources\CustomsClearances\CustomsClearanceResource;

    $clearances = $getRecord()->clearances()->with(['border', 'broker'])->orderBy('id')->get();
@endphp
<div style="display: grid; gap: .75rem; font-size: .875rem;">
    @forelse ($clearances as $clearance)
        <p data-clearance="{{ $clearance->status->value }}" style="display: flex; flex-wrap: wrap; gap: .5rem; align-items: center;">
            <x-filament::badge :color="$clearance->status->getColor()">{{ $clearance->status->getLabel() }}</x-filament::badge>
            <a href="{{ CustomsClearanceResource::getUrl('view', ['record' => $clearance]) }}" style="text-decoration: underline; font-weight: 600;">{{ $clearance->border->name }} · {{ $clearance->direction->getLabel() }}</a>
            <span style="opacity: .75;">{{ $clearance->broker->name ?? __('customs.fields.ourselves') }}@if ($clearance->declaration_no) · <bdi dir="ltr">{{ $clearance->declaration_no }}</bdi>@endif</span>
        </p>
    @empty
        <p style="opacity: .75;">{{ __('customs.hints.none') }}</p>
    @endforelse
</div>
