{{-- Admin: what became of each row of a manufacturer's file. Inline styles only, like certificate.blade.php. --}}
@php
    use App\Filament\Resources\Shipments\ShipmentResource;

    $colors = ['confirmed' => 'success', 'needs_review' => 'warning', 'refused' => 'danger', 'unchanged' => 'gray', 'empty' => 'gray'];
    $why = fn (string $key): string => trans()->has("certificates.{$key}") ? __("certificates.{$key}") : $key;
    $cell = 'padding: .5rem; text-align: start; vertical-align: top;';
@endphp
<div style="overflow-x: auto;">
    <table data-sheet-report style="width: 100%; border-collapse: collapse; font-size: .875rem;">
        <thead>
            <tr>
                @foreach ([__('certificates.sheet.line'), __('certificates.fields.certificate_no'), __('certificates.fields.shipment'), __('certificates.fields.status'), __('certificates.fields.reason')] as $heading)
                    <th scope="col" style="{{ $cell }} font-weight: 600;">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($getRecord()->rows as $row)
                <tr data-line="{{ $row['row'] }}" data-result="{{ $row['result'] }}" style="border-top: 1px solid var(--gray-200);">
                    <td style="{{ $cell }}">{{ $row['row'] }}</td>
                    <td style="{{ $cell }}"><bdi dir="ltr">{{ $row['number'] ?? '—' }}</bdi></td>
                    <td style="{{ $cell }}">
                        @if ($row['tracking'] && $row['result'] !== 'refused')
                            <a href="{{ ShipmentResource::getUrl('view', ['record' => $row['tracking']]) }}" style="text-decoration: underline;"><bdi dir="ltr">{{ $row['tracking'] }}</bdi></a>
                        @else
                            <bdi dir="ltr">{{ $row['tracking'] ?? '—' }}</bdi>
                        @endif
                    </td>
                    <td style="{{ $cell }}"><x-filament::badge :color="$colors[$row['result']]">{{ __('certificates.sheet.result.'.$row['result']) }}</x-filament::badge></td>
                    <td style="{{ $cell }}">{{ implode(' ', array_map($why, $row['why'])) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
