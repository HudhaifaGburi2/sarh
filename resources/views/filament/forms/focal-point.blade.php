{{--
    Admin: click a photo to set its focal point (x and y in percent). Crops such as the
    1200×630 link preview keep this spot in view; the site uses it for object-position.
    Coordinates are physical on purpose (a spot on the photo, not a reading direction),
    so the picker is dir="ltr". Inline styles: the admin uses Filament's compiled CSS.
--}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @php
        $record = $getRecord();
        $src = $record instanceof \App\Models\Media ? $record->getAvailableUrl(['card-jpg']) : null;
    @endphp
    <div
        dir="ltr"
        x-data="{
            state: $wire.$entangle(@js($getStatePath())),
            pick(event) {
                const box = event.currentTarget.getBoundingClientRect()
                this.state = {
                    x: Math.round(((event.clientX - box.left) / box.width) * 100),
                    y: Math.round(((event.clientY - box.top) / box.height) * 100),
                }
            },
        }"
    >
        @if ($src)
            <div data-focal-picker style="position: relative; display: inline-block; max-width: 100%; line-height: 0; cursor: crosshair;" x-on:click="pick($event)">
                <img src="{{ $src }}" alt="" style="max-width: 100%; max-height: 22rem; border-radius: .5rem;">
                <span
                    aria-hidden="true"
                    style="position: absolute; width: 1.25rem; height: 1.25rem; margin: -.625rem 0 0 -.625rem; border-radius: 9999px; border: 2px solid white; box-shadow: 0 0 0 2px var(--primary-600), 0 1px 4px rgb(0 0 0 / .4); pointer-events: none;"
                    x-bind:style="{ left: (state?.x ?? 50) + '%', top: (state?.y ?? 50) + '%' }"
                ></span>
            </div>
            <p style="margin-block-start: .5rem; font-size: .75rem; color: var(--gray-500);" x-text="`x ${state?.x ?? 50}%  ·  y ${state?.y ?? 50}%`"></p>
        @endif
    </div>
</x-dynamic-component>
