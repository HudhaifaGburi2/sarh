<div class="flex flex-col gap-s-5" data-account-page="requests">
    <h2 class="heading heading-sub text-h4">{{ __('partners.pages.requests') }}</h2>
    @if ($company->status === \App\Enums\OrganizationStatus::Pending)
        <x-account.alert>{{ __('account.pending') }}</x-account.alert>
    @endif
    @if ($requests->isEmpty())
        <x-empty-state icon="file-text" :title="__('account.empty_title')" :text="__('account.empty_text')">
            <x-button :href="route('quote.create')">{{ __('site.cta.request_quotation') }}</x-button>
        </x-empty-state>
    @else
        <ul class="flex flex-col gap-s-3">
            @foreach ($requests as $request)
                <li class="flex flex-wrap items-start justify-between gap-s-3 rounded-md border border-border bg-surface p-s-5" data-request="{{ $request->reference }}">
                    <div class="flex flex-col gap-s-1">
                        <p class="text-md font-semibold">{{ $request->productName() ?: __('account.general_request') }}</p>
                        <p class="text-sm text-ink-muted">{{ $request->quantityLabel(app()->getLocale()) }} · {{ $request->countryName() }}</p>
                        <p class="text-xs text-ink-muted"><bdi dir="ltr">{{ $request->reference }}</bdi> · {{ __('account.sent_on', ['date' => $request->created_at?->timezone(config('sarh.display_timezone'))->locale(app()->getLocale())->translatedFormat('j F Y')]) }}</p>
                        @if ($offer = $request->latestOffer)
                            <p class="text-sm" data-offer>{{ __('account.offer', ['price' => \App\Support\Money::text($offer->price_per_ton, $offer->currency), 'total' => \App\Support\Money::text($offer->total(), $offer->currency), 'day' => \App\Quotes\OfferMessage::day($offer->valid_until, app()->getLocale())]) }}</p>
                        @endif
                    </div>
                    <x-badge :variant="['won' => 'success', 'lost' => 'neutral'][$request->status->value] ?? 'info'">{{ __('account.status.'.$request->status->value) }}</x-badge>
                </li>
            @endforeach
        </ul>
        <x-button class="self-start" variant="ghost" :href="route('quote.create')">{{ __('site.cta.request_quotation') }}</x-button>
    @endif
</div>
