@use('App\Enums\PermitStatus')
<div class="flex flex-col gap-s-6" data-account-page="permits">
    <div class="flex flex-col gap-s-1">
        <h2 class="heading heading-sub text-h4">{{ __('permits.page.title') }}</h2>
        <p class="max-w-text text-sm text-ink-muted">{{ __('permits.page.text') }}</p>
    </div>
    @if ($lists->isEmpty())
        <x-empty-state icon="file-text" :title="__('permits.page.none')" :text="__('permits.page.none_text')" />
    @else
        <ul class="flex flex-col gap-s-4">
            @foreach ($lists as $list)
                @php($isWaiting = $list->status === PermitStatus::Sent)
                <li wire:key="permit-{{ $list->id }}" class="flex flex-col gap-s-4 rounded-md border border-border bg-surface p-s-5" data-permit="{{ $list->reference }}">
                    <div class="flex flex-wrap items-center justify-between gap-s-3">
                        <h3 class="text-md font-semibold wrap-anywhere">{{ $list->company() }}</h3>
                        <x-badge :variant="$isWaiting ? 'warning' : 'success'">{{ __('permits.page.'.($isWaiting ? 'waiting' : 'running')) }}</x-badge>
                    </div>
                    <dl class="grid grid-cols-2 gap-s-4 md:grid-cols-4">
                        <x-account.fact :label="__('permits.page.axis')">{{ $list->axis->label() }}</x-account.fact>
                        <x-account.fact :label="__('permits.page.count')">{{ $list->names_count - $list->refused_count }}</x-account.fact>
                        <x-account.fact :label="__('permits.page.'.($isWaiting ? 'sent' : 'until'))"><bdi dir="ltr">{{ ($isWaiting ? $list->sent_at?->timezone(config('sarh.display_timezone')) : $list->ends_on)?->format('Y-m-d') }}</bdi></x-account.fact>
                        <x-account.fact :label="__('permits.fields.reference')"><bdi dir="ltr">{{ $list->reference }}</bdi></x-account.fact>
                    </dl>
                    <div class="flex flex-wrap gap-s-3">
                        <x-button icon="download" wire:click="download({{ $list->id }})" wire:loading.attr="disabled" wire:target="download({{ $list->id }})" data-download>{{ __('permits.page.download') }}</x-button>
                        @if ($isWaiting)
                            <x-button variant="secondary" icon="check" wire:click="approve({{ $list->id }})" wire:confirm="{{ __('permits.page.approve_ask') }}" wire:loading.attr="disabled" data-approve>{{ __('permits.page.approved') }}</x-button>
                        @endif
                        <x-button variant="ghost" wire:click="toggle({{ $list->id }})" aria-expanded="{{ $open === $list->id ? 'true' : 'false' }}" data-names>{{ __('permits.page.'.($open === $list->id ? 'hide' : 'show')) }}</x-button>
                    </div>
                    @if ($isWaiting)<p class="max-w-text text-xs text-ink-muted">{{ __('permits.page.approve_hint') }}</p>@endif
                    @if ($open === $list->id && $names)
                        <ul class="flex flex-col divide-y divide-border border-t border-border" aria-label="{{ __('permits.page.names') }}">
                            @foreach ($names as $name)
                                <li wire:key="name-{{ $name->id }}" class="flex items-center justify-between gap-s-3 py-s-2" data-name="{{ $name->id }}">
                                    <span class="flex min-w-0 flex-col gap-0.5">
                                        <span @class(['text-sm font-semibold wrap-anywhere', 'text-ink-muted line-through' => $name->refused_at])>{{ $name->full_name }}</span>
                                        <span class="text-xs text-ink-muted"><bdi dir="ltr">{{ $name->plate }}</bdi></span>
                                    </span>
                                    <button type="button" wire:click="mark({{ $name->id }}, {{ $name->refused_at ? 'false' : 'true' }})" class="link min-h-11 shrink-0 text-sm font-semibold" data-mark>{{ __('permits.page.'.($name->refused_at ? 'allow' : 'refuse')) }}</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
        <p class="max-w-text text-xs text-ink-muted">{{ __('partners.groups.private') }}</p>
    @endif
</div>
