{{--
    Admin: what happened on a trip, newest first. Inline styles only: the admin uses
    Filament's compiled CSS, not the site's.
--}}
@php
    use App\Enums\ShipmentEventType;

    $events = $getRecord()->events()->with(['user', 'site'])->get()->reverse();
    $time = fn ($at) => $at->setTimezone($tz)->format('Y-m-d H:i');
@endphp
<ol data-shipment-timeline style="display: grid; gap: .875rem; margin: 0; padding: 0; list-style: none;">
    @foreach ($events as $event)
        <li style="display: grid; grid-template-columns: .625rem 1fr; gap: .75rem; align-items: start;">
            <span aria-hidden="true" style="margin-block-start: .375rem; width: .625rem; height: .625rem; border-radius: 999px; background: var(--{{ $event->to_status?->getColor() ?? 'gray' }}-500);"></span>
            <div style="display: grid; gap: .125rem;">
                <p style="font-size: .875rem; font-weight: 500;">{{ $event->type === ShipmentEventType::Status ? $event->to_status?->getLabel() : $event->type->label() }}</p>
                @if ($event->note)
                    <p style="font-size: .875rem; white-space: pre-line;">{{ $event->note }}</p>
                @endif
                <p style="font-size: .75rem; opacity: .7;">
                    <time datetime="{{ $event->occurred_at->toIso8601String() }}"><bdi dir="ltr">{{ $time($event->occurred_at) }}</bdi></time>
                    · {{ $event->source->label() }}@if ($event->user) · {{ $event->user->name }}@endif
                    @if ($event->created_at->diffInMinutes($event->occurred_at, true) > 15)
                        · {{ __('shipments.fields.heard', ['time' => $time($event->created_at)]) }}
                    @endif
                    @if ($event->mapUrl())
                        · <a href="{{ $event->mapUrl() }}" target="_blank" rel="noopener" style="text-decoration: underline;">{{ __('shipments.actions.map') }}</a>
                    @endif
                </p>
            </div>
        </li>
    @endforeach
</ol>
