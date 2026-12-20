{{-- Same page in the other language. Codes stay Latin; the label is in the target language. --}}
@php
    $current = app()->getLocale();
    $target = $current === 'ar' ? 'en' : 'ar';
    // Keeps the page's own query (a category filter) but not campaign tags: cached pages are
    // shared between visitors, and the tags of one must not follow another.
    $query = \Illuminate\Support\Arr::except(request()->query(), config('responsecache.ignored_query_parameters'));
    $url = LaravelLocalization::getLocalizedURL($target, request()->url().($query ? '?'.http_build_query($query) : ''), [], true);
@endphp
<a href="{{ $url }}" hreflang="{{ $target }}" lang="{{ $target }}" rel="alternate"
   aria-label="{{ __('site.lang.switch_label') }}" data-track="lang_switch" data-track-to="{{ $target }}"
   {{ $attributes->class('inline-flex min-h-11 items-center rounded-pill border border-current px-s-4 text-xs font-semibold transition-colors duration-(--dur-2) hover:text-teal-300') }}>
    {{ __('site.lang.switch_to') }}
</a>
