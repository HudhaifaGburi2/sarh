@use('App\Customs\Pack')
<div class="flex flex-col gap-s-6" data-account-page="clearances">
    <h2 class="heading heading-sub text-h4">{{ __('partners.pages.clearances') }}</h2>
    @if ($open->isEmpty() && $done->isEmpty())
        <x-empty-state icon="file-text" :title="__('customs.broker.none')" :text="__('customs.broker.none_text')" />
    @endif
    @foreach (['open' => $open, 'done' => $done] as $group => $clearances)
        @continue($clearances->isEmpty())
        <section class="flex flex-col gap-s-3" data-group="{{ $group }}">
            <h3 class="text-md font-semibold">{{ __('customs.broker.'.($group === 'open' ? 'waiting' : 'cleared')) }}</h3>
            <ul class="flex flex-col gap-s-3">
                @foreach ($clearances as $clearance)
                    @php($trip = $clearance->shipment)
                    <li wire:key="customs-{{ $clearance->id }}" class="relative flex flex-col gap-s-4 rounded-md border border-border bg-surface p-s-5 transition-colors hover:border-navy-700" data-clearance="{{ $clearance->id }}" data-status="{{ $clearance->status->value }}">
                        <div class="flex flex-wrap items-center justify-between gap-s-3">
                            <h4 class="text-md font-semibold">
                                <a href="{{ route('account.clearance', [$company, $clearance->id]) }}" wire:navigate class="after:absolute after:inset-0"><bdi dir="ltr">{{ $trip->plate ?? $trip->tracking_no }}</bdi> · {{ $clearance->border->name }}</a>
                            </h4>
                            <x-account.customs-status :status="$clearance->status" />
                        </div>
                        <dl class="grid grid-cols-2 gap-s-4 md:grid-cols-4">
                            <x-account.fact :label="__('customs.fields.trip')">{{ $trip->status->label() }}</x-account.fact>
                            <x-account.fact :label="$trip->product->localized('name')->text">{{ \App\Support\Weight::label($trip->certificate?->isConfirmed() ? $trip->certificate->net_kg : $trip->planned_kg) ?: '—' }}</x-account.fact>
                            @if ($group === 'open')
                                <x-account.fact :label="__('customs.fields.papers')"><bdi dir="ltr">{{ Pack::forBroker($clearance)->count() }}</bdi></x-account.fact>
                            @else
                                <x-account.fact :label="__('customs.fields.cleared_at')"><x-day :at="$clearance->cleared_at" /></x-account.fact>
                            @endif
                            <x-account.fact :label="__('customs.fields.declaration_no')"><bdi dir="ltr">{{ $clearance->declaration_no ?? '—' }}</bdi></x-account.fact>
                        </dl>
                        @if ($clearance->remark)<p class="text-sm">{{ $clearance->remark }}</p>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</div>
