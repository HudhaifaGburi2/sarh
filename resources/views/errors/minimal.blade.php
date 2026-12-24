{{--
    Every error page (404, 419, 500, 503 …): Laravel's own errors::* views extend this one and
    give the code. It must work when the rest does not, so it reads no database and no session:
    the language comes from the address, Arabic when the address has none.
--}}
@php
    $code = trim($__env->yieldContent('code'));
    $text = \Illuminate\Support\Facades\Lang::has("errors.{$code}") ? $code : 'other';
    $area = request()->segment(1);
    $asked = (string) ($area === 'driver' ? request()->segment(2) : $area);
    $locale = \App\Support\Locales::supports($asked) ? $asked : ($area === 'admin' ? app()->getLocale() : \App\Support\Locales::SOURCE);
    app()->setLocale($locale);
    $home = match ($area) {
        'admin' => url('admin'),
        'driver' => url($locale === \App\Support\Locales::SOURCE ? 'driver' : "driver/{$locale}"),
        default => url($locale),
    };
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ \App\Support\Locales::dir($locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ __("errors.{$text}.title") }} | {{ config("sarh.short_name.{$locale}") }}</title>
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="{{ \App\Support\BrandTokens::get('navy-900') }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite('resources/css/app.css')
</head>
<body class="theme-dark flex min-h-svh flex-col bg-navy-900 text-ink antialiased" data-error="{{ $code }}">
    <header class="px-s-5 py-s-5"><a href="{{ $home }}" class="inline-block rounded-sm"><x-logo variant="reverse" :width="168" :locale="$locale" /></a></header>
    <main class="flex flex-1 flex-col items-center justify-center gap-s-4 px-s-5 pb-s-9 text-center">
        <p class="text-md font-semibold text-teal-300"><bdi dir="ltr">{{ $code }}</bdi></p>
        <h1 class="heading text-h2">{{ __("errors.{$text}.title") }}</h1>
        <p class="max-w-[42ch] text-md text-ink-muted">{{ __("errors.{$text}.text") }}</p>
        <div class="mt-s-4 flex flex-wrap justify-center gap-s-3">
            <x-button :href="$home" size="lg" :navigate="false">{{ __('errors.home') }}</x-button>
            @if ($code === '404' && ! in_array($area, ['admin', 'driver'], true))
                <x-button variant="ghost" size="lg" :href="url($locale.'/products')" :navigate="false">{{ __('errors.products') }}</x-button>
            @endif
        </div>
    </main>
</body>
</html>
