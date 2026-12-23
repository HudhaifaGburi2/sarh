{{-- Everything we told the driver, the newest first. --}}
<section data-view="news" class="flex flex-col gap-s-5">
    <h1 tabindex="-1" class="heading text-h2 outline-none">{{ __('news.title') }}</h1>
    @include('driver.partials.push', ['always' => false])
    <div x-show="!news.length" class="flex flex-col items-center gap-s-3 py-s-6 text-center" data-no-news>
        <x-icon name="bell" :size="48" class="text-teal-600" />
        <p class="text-lg font-semibold">{{ __('news.none') }}</p>
        <p class="text-md text-ink-muted">{{ __('news.none_text') }}</p>
    </div>
    <ul class="flex flex-col gap-s-3">
        <template x-for="item in news" x-bind:key="item.id">
            <li>
                <button type="button" x-on:click="go(item.link)" x-bind:data-news="item.kind" x-bind:data-new="item.is_new"
                    class="flex w-full items-start gap-s-3 rounded-md border bg-surface p-s-4 text-start" x-bind:class="item.is_new ? 'border-2 border-teal-600' : 'border-border'">
                    <span class="min-w-0">
                        <span class="block text-md font-semibold" x-text="item.title"></span>
                        <span class="block text-md" x-text="item.text"></span>
                        <span class="block text-sm text-ink-muted"><span x-show="item.is_new" class="font-semibold text-teal-700">{{ __('news.new') }} · </span><span x-text="moment(item.at)"></span></span>
                    </span>
                </button>
            </li>
        </template>
    </ul>
</section>
