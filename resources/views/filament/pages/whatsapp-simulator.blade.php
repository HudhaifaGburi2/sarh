{{-- Transport › Try the bot (App\Filament\Pages\WhatsAppSimulator). --}}
<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">{{ __('bot.admin.simulator') }}</x-slot>
        <x-slot name="description">{{ __('bot.admin.simulator_hint') }}</x-slot>

        <div style="max-width: 30rem; margin-inline: auto; display: grid; gap: 1rem">
            <label style="display: grid; gap: .25rem">
                <span class="text-sm">{{ __('bot.admin.simulator_phone') }}</span>
                <x-filament::input.wrapper :valid="! $errors->has('phone')">
                    <x-filament::input id="sim-phone" type="tel" dir="ltr" wire:model.live.debounce.600ms="phone" />
                </x-filament::input.wrapper>
                @error('phone') <span class="text-sm" style="color: var(--danger-600)">{{ $message }}</span> @enderror
            </label>

            {{-- A driver waits for the queue: look for new answers every two seconds. --}}
            <div id="sim-chat" wire:poll.2s role="log" style="display: flex; flex-direction: column; gap: .75rem; min-height: 20rem; padding: 1rem; border-radius: .75rem; background: var(--gray-100)">
                @forelse ($this->messages() as $message)
                    @php($mine = $message->direction === \App\Models\WhatsAppMessage::IN)
                    @php($meta = $message->payload['interactive'] ?? [])
                    <div wire:key="message-{{ $message->id }}" data-from="{{ $mine ? 'driver' : 'bot' }}"
                         style="max-width: 85%; align-self: {{ $mine ? 'flex-end' : 'flex-start' }}; padding: .625rem .875rem; border-radius: .75rem; background: {{ $mine ? 'var(--success-100)' : 'white' }}; color: var(--gray-950); display: grid; gap: .5rem">
                        @if ($image = $meta['header']['image']['link'] ?? $message->payload['image']['link'] ?? null)
                            <img src="{{ $image }}" alt="" style="border-radius: .5rem; max-height: 14rem; width: 100%; object-fit: cover; object-position: top">
                        @endif
                        @if ($video = $meta['header']['video']['link'] ?? null)
                            <video src="{{ $video }}" controls playsinline preload="metadata" style="border-radius: .5rem; max-height: 20rem; width: 100%; background: var(--gray-950)"></video>
                        @endif
                        <span dir="auto" style="white-space: pre-line; overflow-wrap: anywhere">{!! preg_replace('/\*([^*\n]+)\*/u', '<strong>$1</strong>', e($meta['body']['text'] ?? $message->payload['text']['body'] ?? ($message->body ?: null) ?? ($mine ? ($message->kind === 'image' ? '📷' : ($message->kind === 'audio' ? '🎤' : '…')) : __('bot.admin.private')))) !!}</span>
                        @foreach ($meta['action']['buttons'] ?? [] as $button)
                            <x-filament::button color="gray" size="sm" wire:click="choose({{ \Illuminate\Support\Js::from($button['reply']['id']) }}, {{ \Illuminate\Support\Js::from($button['reply']['title']) }})" data-button="{{ $button['reply']['id'] }}">{{ $button['reply']['title'] }}</x-filament::button>
                        @endforeach
                        @foreach ($this->templateButtons($message) as $id => $title)
                            <x-filament::button color="gray" size="sm" wire:click="choose({{ \Illuminate\Support\Js::from($id) }}, {{ \Illuminate\Support\Js::from($title) }})" data-button="{{ $id }}">{{ $title }}</x-filament::button>
                        @endforeach
                        @if ($rows = $meta['action']['sections'][0]['rows'] ?? [])
                            <details wire:ignore.self>
                                <summary style="cursor: pointer; font-weight: 600">{{ $meta['action']['button'] }}</summary>
                                <div style="display: grid; gap: .375rem; margin-top: .5rem">
                                    @foreach ($rows as $row)
                                        <x-filament::button color="gray" size="sm" wire:click="choose({{ \Illuminate\Support\Js::from($row['id']) }}, {{ \Illuminate\Support\Js::from($row['title']) }})" data-button="{{ $row['id'] }}">{{ $row['title'] }}@isset($row['description']) · {{ $row['description'] }}@endisset</x-filament::button>
                                    @endforeach
                                </div>
                            </details>
                        @endif
                        @if ($link = $meta['action']['parameters'] ?? null)
                            <x-filament::button tag="a" color="gray" size="sm" :href="$link['url']" target="_blank">{{ $link['display_text'] }}</x-filament::button>
                        @endif
                    </div>
                @empty
                    <p class="text-sm" style="margin: auto; color: var(--gray-600)">{{ __('bot.admin.simulator_empty') }}</p>
                @endforelse
            </div>

            <form wire:submit="write" style="display: grid; grid-template-columns: 1fr auto; gap: .5rem">
                <x-filament::input.wrapper>
                    <x-filament::input id="sim-text" wire:model="text" :placeholder="__('bot.admin.simulator_write')" :aria-label="__('bot.admin.simulator_write')" autocomplete="off" />
                </x-filament::input.wrapper>
                <x-filament::button type="submit" id="sim-send">{{ __('bot.admin.simulator_send') }}</x-filament::button>
            </form>
            <div style="display: flex; gap: 1rem; align-items: center; flex-wrap: wrap">
                <label class="text-sm">{{ __('bot.admin.simulator_photo') }} <input id="sim-photo" type="file" accept="image/*" wire:model="photo"></label>
                <x-filament::button color="gray" size="sm" wire:click="voice" id="sim-voice">{{ __('bot.admin.simulator_voice') }}</x-filament::button>
            </div>
            @error('photo') <span class="text-sm" style="color: var(--danger-600)">{{ $message }}</span> @enderror
        </div>
    </x-filament::section>
</x-filament-panels::page>
