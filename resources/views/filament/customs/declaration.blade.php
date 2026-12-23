{{-- Admin: what has to be declared for a truck, from our records. --}}
@php
    use App\Customs\Declaration;

    $driver = $getRecord()->shipment->driver;
    $facts = Declaration::of($getRecord(), app()->getLocale(), $driver !== null && auth()->user()->can('viewPrivate', $driver));
@endphp
<dl style="display: grid; grid-template-columns: repeat(auto-fill, minmax(14rem, 1fr)); gap: 1rem; font-size: .875rem;">
    @foreach ($facts as $field => $value)
        <div data-fact="{{ $field }}">
            <dt style="opacity: .75;">{{ __('customs.declare.'.$field) }}</dt>
            <dd style="margin: 0; font-weight: 500; overflow-wrap: anywhere;">@if (blank($value)) — @elseif (in_array($field, Declaration::LATIN, true)) <bdi dir="ltr">{{ Declaration::text($value) }}</bdi> @else {{ Declaration::text($value) }} @endif</dd>
        </div>
    @endforeach
</dl>
