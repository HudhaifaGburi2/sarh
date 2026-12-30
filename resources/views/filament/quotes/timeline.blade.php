{{--
    Admin: a request's history, newest first: status changes, assignment, WhatsApp opened
    (activity log, log name "quotes") and the team's notes. Inline styles only: the admin
    uses Filament's compiled CSS, not the site's.
--}}
@php
    use App\Enums\QuoteStatus;

    $record = $getRecord();
    $tz = config('sarh.display_timezone');
    $staff = \App\Models\User::query()->pluck('name', 'id');
    $label = fn ($value) => QuoteStatus::tryFrom((string) $value)?->getLabel() ?? (string) $value;
    $events = collect();

    foreach ($record->activitiesAsSubject()->with('causer')->get() as $activity) {
        $new = $activity->attribute_changes['attributes'] ?? [];
        $old = $activity->attribute_changes['old'] ?? [];
        $by = $activity->causer?->name;

        if ($activity->event === 'created') {
            $events->push(['at' => $activity->created_at, 'text' => __('quote.admin.timeline.created'), 'by' => __('quote.admin.timeline.system'), 'tone' => 'warning']);
            continue;
        }
        if (array_key_exists('status', $new)) {
            $events->push(['at' => $activity->created_at, 'text' => __('quote.admin.timeline.status', ['from' => $label($old['status'] ?? ''), 'to' => $label($new['status'])]), 'by' => $by, 'tone' => 'info']);
        }
        if (array_key_exists('assigned_to', $new)) {
            $events->push(['at' => $activity->created_at, 'text' => $new['assigned_to'] ? __('quote.admin.timeline.assigned', ['name' => $staff[$new['assigned_to']] ?? '#'.$new['assigned_to']]) : __('quote.admin.timeline.unassigned'), 'by' => $by, 'tone' => 'gray']);
        }
        if (! empty($new['whatsapp_opened_at'])) {
            $events->push(['at' => $activity->created_at, 'text' => __('quote.admin.timeline.whatsapp'), 'by' => null, 'tone' => 'success']);
        }
    }

    foreach ($record->notes()->with('author')->get() as $note) {
        $events->push(['at' => $note->created_at, 'text' => $note->body, 'by' => $note->author?->name, 'tone' => 'gray', 'note' => true]);
    }

    foreach ($record->offers()->with(['quoteRequest', 'sender'])->get() as $offer) {
        $events->push(['at' => $offer->created_at, 'text' => __('quote.admin.timeline.offer', ['price' => \App\Support\Money::text($offer->price_per_ton, $offer->currency), 'number' => $offer->number()]), 'by' => $offer->sender?->name, 'tone' => 'success']);
    }

    $events = $events->sortByDesc('at')->values();
@endphp
<ol data-quote-timeline style="display: grid; gap: .875rem; margin: 0; padding: 0; list-style: none;">
    @foreach ($events as $event)
        <li style="display: grid; grid-template-columns: .625rem 1fr; gap: .75rem; align-items: start;">
            <span aria-hidden="true" style="margin-block-start: .375rem; width: .625rem; height: .625rem; border-radius: 999px; background: var(--{{ $event['tone'] }}-500);"></span>
            <div style="display: grid; gap: .125rem;">
                <p style="font-size: .875rem; color: var(--gray-950); {{ ! empty($event['note']) ? 'white-space: pre-line;' : 'font-weight: 500;' }}">
                    @if (! empty($event['note']))<span style="font-weight: 600;">{{ __('quote.admin.timeline.note') }}:</span> @endif{{ $event['text'] }}
                </p>
                <p style="font-size: .75rem; color: var(--gray-500);">
                    <time datetime="{{ $event['at']?->toIso8601String() }}"><bdi dir="ltr">{{ $event['at']?->setTimezone($tz)->format('Y-m-d H:i') }}</bdi></time>@if ($event['by']) · {{ $event['by'] }}@endif
                </p>
            </div>
        </li>
    @endforeach
</ol>
