{{-- schema.org JSON-LD (App\Support\StructuredData). data: one object, or a list of them. --}}
@props(['data'])
@foreach (array_is_list($data) ? $data : [$data] as $item)
    <script type="application/ld+json">{!! \App\Support\StructuredData::encode($item) !!}</script>
@endforeach
