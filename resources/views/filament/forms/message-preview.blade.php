{{--
    Admin: a WhatsApp message as the customer will send it, filled from a sample request.
    Inline styles only: the admin uses Filament's compiled CSS, not the site's.
--}}
<div data-message-preview="{{ $locale }}" style="display: grid; gap: .5rem;">
    <p style="font-size: .875rem; font-weight: 500;">{{ $label }}</p>
    <div style="border-radius: .75rem; padding: .875rem 1rem; background: color-mix(in oklab, var(--success-500) 12%, transparent); border: 1px solid color-mix(in oklab, var(--success-500) 30%, transparent);">
        <p lang="{{ $locale }}" dir="{{ $dir ?? \App\Support\Locales::dir($locale) }}" style="white-space: pre-wrap; overflow-wrap: anywhere; font-size: .875rem; line-height: 1.6;">{{ $message }}</p>
    </div>
    @isset($max)
        <p style="font-size: .75rem; color: {{ $length > $max ? 'var(--danger-600)' : 'var(--gray-500)' }};">{{ __('quote.settings.length', ['count' => $length, 'max' => $max]) }}</p>
    @endisset
</div>
