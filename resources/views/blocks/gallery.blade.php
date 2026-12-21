{{-- Page photos with their captions, in the order chosen in the block. --}}
@php $photos = $block->mediaList('images'); @endphp
@if ($photos !== [])
    <x-section>
        <x-container size="wide" class="flex flex-col gap-s-7">
            @unless ($block->text('title')->isEmpty())
                <div class="flex flex-col justify-between gap-s-4 md:flex-row md:items-end">
                    <x-localized :text="$block->text('title')" as="h2" data-reveal="fade-up" class="heading text-h2" />
                    @unless ($block->text('lead')->isEmpty())
                        <x-localized :text="$block->text('lead')" as="p" class="max-w-[46ch] text-ink-muted" />
                    @endunless
                </div>
            @endunless
            <ul class="grid gap-s-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($photos as $photo)
                    <li data-reveal="fade-up" data-reveal-delay="{{ ($loop->index % 3) * 60 }}">
                        <figure class="flex flex-col gap-s-3">
                            <x-image :image="$photo->responsiveImage()" :alt="$photo->alt()" ratio="4/3" sizes="(min-width: 1024px) 31vw, (min-width: 640px) 46vw, 92vw"
                                :position="$photo->objectPosition()" class="rounded-md" />
                            @if ($photo->caption())
                                <figcaption class="text-sm text-ink-muted">{{ $photo->caption() }}</figcaption>
                            @endif
                        </figure>
                    </li>
                @endforeach
            </ul>
        </x-container>
    </x-section>
@endif
