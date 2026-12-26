{{--
    Admin: where the reading of استمارة السائق stands, and why it failed. Inline styles only: the
    admin uses Filament's compiled CSS, not the site's.
--}}
@php
    use App\Drivers\Reading\DriverPapers;
    use App\Enums\DriverDocument;
    use App\Enums\ReadingStatus;
    use App\Filament\Resources\Drivers\Actions\FormReadingActions;

    $driver = $getRecord();
    $reading = FormReadingActions::reading($driver);
    $doubts = $reading?->status === ReadingStatus::Check && $driver->status->isEditable() ? app(DriverPapers::class)->doubts($driver, $reading) : [];
    $read = $reading->values ?? [];
    // A newer photo of a file that is already complete waits for someone to confirm it.
    $isInFile = $read !== [] && $driver->full_name === $read['full_name'] && $driver->vehicle?->registration_no === $read['registration_no'];
    $state = match (true) {
        ! $driver->document(DriverDocument::DriverForm) => 'none',
        $reading === null => 'unread',
        $reading->isStuck(), $reading->status === ReadingStatus::Failed => 'failed',
        $reading->status === ReadingStatus::Check => $doubts !== [] ? 'doubts' : ($isInFile ? 'filled' : 'waiting'),
        default => $reading->status->value,
    };
@endphp
<div data-form-reading="{{ $state }}" @if ($state === 'queued') wire:poll.4s @endif style="display: grid; gap: .5rem; font-size: .875rem;">
    <p><x-filament::badge :color="['confirmed' => 'success', 'filled' => 'success', 'failed' => 'danger', 'doubts' => 'warning', 'waiting' => 'warning'][$state] ?? 'gray'" style="display: inline-flex;">{{ __("logistics.reading.state.{$state}") }}</x-filament::badge></p>
    @if ($state === 'failed')
        <p>{{ __('logistics.reading.why.'.$reading->why()) }}</p>
        @if ($reading->reason)
            <p style="opacity: .75;"><bdi dir="ltr">{{ $reading->reason }}</bdi></p>
        @endif
    @elseif ($state === 'doubts')
        <p>{{ __('logistics.reading.doubts_hint') }}</p>
        <ul data-doubts style="margin: 0; padding-inline-start: 1.125rem; list-style: disc;">
            @foreach ($doubts as $row => $problem)
                <li><strong>{{ __('logistics.fields.'.($row === 'phone' ? 'form_phone' : $row)) }}</strong>: {{ $problem }}</li>
            @endforeach
        </ul>
    @elseif ($state === 'filled')
        <p>{{ __('logistics.reading.filled_hint') }}</p>
    @endif
</div>
