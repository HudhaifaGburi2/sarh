@php
    $partners = collect(app(\App\Settings\SiteSettings::class)->partners)
        ->filter(fn ($partner) => is_array($partner) && filled($partner['name'] ?? null))->values()->all();
@endphp
@if ($partners !== [])
    <x-logo-strip :partners="$partners" :title="$block->text('title')" />
@endif
