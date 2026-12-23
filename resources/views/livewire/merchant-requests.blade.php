<div data-account>
    @if ($user)
        <div class="flex flex-col gap-s-6">
            <div class="flex flex-wrap items-center justify-between gap-s-4">
                <h2 class="heading heading-sub text-h3">{{ $company->name ?? __('account.welcome', ['name' => \App\Support\Phone::masked((string) $user->phone_e164)]) }}</h2>
                <x-button variant="ghost" size="sm" wire:click="signOut">{{ __('account.sign_out') }}</x-button>
            </div>
            @if ($company?->status === \App\Enums\OrganizationStatus::Pending)
                <p class="rounded-md bg-amber-100 p-s-4 text-navy-900">{{ __('account.pending') }}</p>
            @endif
            @if ($requests->isEmpty())
                <x-empty-state icon="file-text" :title="__('account.empty_title')" :text="__('account.empty_text')">
                    <x-button :href="route('quote.create')">{{ __('site.cta.request_quotation') }}</x-button>
                </x-empty-state>
            @else
                <ul class="flex flex-col gap-s-3">
                    @foreach ($requests as $request)
                        <li class="flex flex-col gap-s-2 rounded-md border border-border bg-surface p-s-5" data-request="{{ $request->reference }}">
                            <div class="flex flex-col gap-s-1">
                                <p class="text-md font-semibold">{{ $request->productName() ?: __('account.general_request') }}</p>
                                <p class="text-sm text-ink-muted">{{ $request->quantityLabel(app()->getLocale()) }} · {{ $request->countryName() }}</p>
                                <p class="text-xs text-ink-muted"><bdi dir="ltr">{{ $request->reference }}</bdi> · {{ __('account.sent_on', ['date' => $request->created_at?->timezone(config('sarh.display_timezone'))->locale(app()->getLocale())->translatedFormat('j F Y')]) }}</p>
                            </div>
                            <x-badge class="self-start" :variant="['won' => 'success', 'lost' => 'neutral'][$request->status->value] ?? 'info'">{{ __('account.status.'.$request->status->value) }}</x-badge>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @elseif ($sentTo)
        {{-- Marks around the number keep it left to right inside Arabic text. --}}
        @php($codeHint = __('account.code_hint', ['phone' => "\u{2066}{$masked}\u{2069}"]))
        <form wire:submit="verify" novalidate class="flex max-w-md flex-col gap-s-5">
            <x-input name="code" wire:model="code" :label="__('account.code')" :hint="$codeHint" ltr
                inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="text-lg tracking-[.3em]" />
            @error('phone') <p class="text-sm font-medium text-danger" role="alert">{{ $message }}</p> @enderror
            <x-button type="submit" size="lg">{{ __('account.verify') }}</x-button>
            <div class="flex flex-wrap gap-s-5">
                <button type="button" wire:click="sendCode" class="link min-h-11 text-sm font-semibold">{{ __('account.resend') }}</button>
                <button type="button" wire:click="changePhone" class="link min-h-11 text-sm font-semibold">{{ __('account.change_phone') }}</button>
            </div>
        </form>
    @else
        <form wire:submit="sendCode" novalidate class="flex max-w-md flex-col gap-s-5">
            <x-phone-input name="phone" wire:model="phone" :label="__('account.phone')" :hint="__('account.phone_hint')" />
            <x-button type="submit" size="lg" icon="whatsapp">{{ __('account.send') }}</x-button>
        </form>
    @endif
</div>
