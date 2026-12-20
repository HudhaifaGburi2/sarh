{{--
    Admin: how the page shows in a search result and as a WhatsApp link card.
    Inline styles only: the admin uses Filament's compiled CSS, not the site's.
--}}
<div style="display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr));">
    <div>
        <p class="fi-fo-field-label-content" style="margin-block-end: .5rem; font-size: .875rem; font-weight: 500;">{{ __('admin.seo.preview_google') }}</p>
        <div style="border: 1px solid var(--gray-200); border-radius: .75rem; padding: 1rem; background: var(--gray-50);">
            <p dir="ltr" style="font-size: .75rem; color: var(--gray-500); text-align: start; overflow-wrap: anywhere;">{{ $url }}</p>
            <p dir="{{ $dir }}" lang="{{ $locale }}" style="font-size: 1.125rem; color: var(--info-700); margin-block: .25rem;">{{ $title }}</p>
            <p dir="{{ $dir }}" lang="{{ $locale }}" style="font-size: .875rem; color: var(--gray-600);">{{ $description }}</p>
        </div>
    </div>
    <div>
        <p class="fi-fo-field-label-content" style="margin-block-end: .5rem; font-size: .875rem; font-weight: 500;">{{ __('admin.seo.preview_whatsapp') }}</p>
        <div style="border: 1px solid var(--gray-200); border-radius: .75rem; overflow: hidden; background: var(--gray-50); max-width: 22rem;">
            @if ($image)
                <img data-share-preview src="{{ $image }}" alt="" style="display: block; width: 100%; aspect-ratio: 1200 / 630; object-fit: cover;">
            @else
                <div style="aspect-ratio: 1200 / 630; background: var(--gray-200);"></div>
            @endif
            <div style="padding: .75rem;">
                <p dir="{{ $dir }}" lang="{{ $locale }}" style="font-size: .875rem; font-weight: 600; color: var(--gray-900);">{{ $title }}</p>
                <p dir="{{ $dir }}" lang="{{ $locale }}" style="font-size: .75rem; color: var(--gray-600); margin-block-start: .25rem;">{{ \Illuminate\Support\Str::limit($description, 90) }}</p>
                <p dir="ltr" style="font-size: .6875rem; color: var(--gray-500); margin-block-start: .25rem; text-align: start;">{{ parse_url($url, PHP_URL_HOST) }}</p>
            </div>
        </div>
    </div>
</div>
