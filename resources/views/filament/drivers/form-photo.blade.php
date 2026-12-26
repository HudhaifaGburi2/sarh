{{-- Admin: the photo of استمارة السائق beside what was read from it. Every opening is logged (DriverDocumentController). --}}
<a href="{{ $photo }}" target="_blank" rel="noopener" data-form-photo style="display: block; position: sticky; top: 0;">
    <img src="{{ $photo }}" alt="{{ __('logistics.documents.driver_form') }}" style="width: 100%; max-height: 80vh; object-fit: contain; object-position: top; border: 1px solid var(--gray-200); border-radius: .5rem;">
    <span style="display: block; margin-top: .5rem; font-size: .875rem; text-decoration: underline;">{{ __('logistics.reading.open_photo') }}</span>
</a>
