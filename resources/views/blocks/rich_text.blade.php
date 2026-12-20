{{-- Markdown written in the admin. Raw HTML is stripped and unsafe links dropped. --}}
@php $body = $block->text('body'); @endphp
@unless ($body->isEmpty())
    <x-section>
        <x-container size="text" class="flex flex-col gap-s-5">
            @unless ($block->text('title')->isEmpty())
                <x-localized :text="$block->text('title')" as="h2" class="heading text-h2" />
            @endunless
            <div class="rich-text" @if ($body->isFallback) lang="{{ $body->locale }}" dir="{{ \App\Support\Locales::dir($body->locale) }}" @endif>
                {!! \Illuminate\Support\Str::markdown($body->text, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
            </div>
        </x-container>
    </x-section>
@endunless
