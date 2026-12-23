{{-- May the phone ring? Our question comes before the browser's. $always also shows it after "later", and says how it stands. --}}
<div x-show="['ask', 'none'].includes(push) @if ($always) || push @endif" class="{{ $card }}" x-bind:data-push="push">
    <p class="flex items-center gap-s-2 text-md font-semibold"><x-icon name="bell" :size="22" class="shrink-0 text-teal-600" />
        <span x-text="{ on: @js(__('news.push.on')), blocked: @js(__('news.push.blocked')), none: @js(__('news.push.none')) }[push] ?? @js(__('news.push.title'))"></span></p>
    <template x-if="['ask', 'later'].includes(push)">
        <div class="flex flex-col gap-s-3">
            <p class="text-md">{{ __('news.push.text') }}</p>
            <div class="flex gap-s-3">
                <x-driver.button variant="secondary" x-on:click="allowPush()" data-push-yes>{{ __('news.push.yes') }}</x-driver.button>
                <x-driver.button variant="ghost" x-show="push === 'ask'" x-on:click="pushLater()" data-push-later>{{ __('news.push.later') }}</x-driver.button>
            </div>
        </div>
    </template>
</div>
