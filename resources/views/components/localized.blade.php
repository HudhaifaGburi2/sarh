{{-- Text from a translatable field (LocalizedText). When it is the Arabic fallback on an
     English page, the element gets lang="ar" dir="rtl" so it is read and shown correctly. --}}
@props(['text', 'as' => 'span'])
<{{ $as }} {{ $attributes->merge($text->attributes()) }}>{{ $text->text }}</{{ $as }}>
