{{--
    For a form that is loaded into a page later. The site may have been updated while the page was open: then the page still has the old
    script, and new fields do not work in it. So the page loads again, once, and opens the quote sheet where the visitor was
    (reopenQuoteSheet in resources/js/quote.js). The script is here and not in a file, because the page that needs it has the old files.
--}}
@php($build = (string) Vite::manifestHash())
@if ($build !== '')
    <span hidden wire:ignore data-fresh-page x-init="
        if (document.querySelector('meta[name=build]')?.content !== '{{ $build }}' &amp;&amp; sessionStorage.getItem('sarh.build') !== '{{ $build }}') {
            sessionStorage.setItem('sarh.build', '{{ $build }}');
            sessionStorage.setItem('sarh.quote.open', JSON.stringify(window.__quotePrefill ?? {}));
            location.reload();
        }
    "></span>
@endif
