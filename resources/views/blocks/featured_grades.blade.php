@php $grades = \App\Pages\Showcase::featuredGrades(); @endphp
@if ($grades->isNotEmpty())
    <x-grade-rail :grades="$grades" :title="$block->text('title')" />
@endif
