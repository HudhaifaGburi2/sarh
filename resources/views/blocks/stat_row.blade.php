@php $stats = app(\App\Settings\SiteSettings::class)->statsFor(app()->getLocale()); @endphp
@if ($stats !== [])
    <x-stat-row :stats="$stats" :title="$block->text('title')" />
@endif
