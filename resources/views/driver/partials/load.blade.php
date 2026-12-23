{{-- One load: what, from where to where, when and for how much, then one clear button. --}}
<section data-view="load" class="flex flex-col gap-s-5" x-data="{ get item() { return open; } }">
    <div class="flex items-center justify-between gap-s-4">
        <p class="text-md text-ink-muted" x-text="@js(__('driver.load.number')).replace(':number', item.number)" data-number></p>
        <button type="button" class="link min-h-11 text-md font-semibold" x-on:click="show('home')" data-back>{{ __('driver.back') }}</button>
    </div>
    <div class="flex flex-col items-start gap-s-3">
        <h1 tabindex="-1" class="heading text-h2 outline-none" x-text="item.product"></h1>
        @include('driver.partials.chip')
    </div>

    {{-- Two columns, so the button below is on the first screen of a small phone --}}
    <dl class="grid grid-cols-2 gap-x-s-4 gap-y-s-4 rounded-md border border-border bg-surface p-s-5 text-md">
        @foreach (['from' => 'truck', 'to' => 'map-pin', 'dates' => 'calendar-days', 'pay' => 'banknote', 'weight' => 'weight', 'total' => 'package', 'note' => 'info'] as $field => $icon)
            <div @class(['col-span-2' => $field === 'note']) x-show="item.{{ $field }}">
                <dt class="flex items-center gap-s-2 text-sm text-ink-muted"><x-icon :name="$icon" :size="18" class="text-teal-600" />{{ __('driver.load.'.$field) }}</dt>
                <dd class="font-semibold {{ $field === 'pay' ? 'text-lg' : '' }}" x-text="item.{{ $field }}{{ $field === 'pay' ? '?.text' : '' }}" data-field="{{ $field }}"></dd>
            </div>
        @endforeach
    </dl>

    <div x-show="item.refusal === undefined && online" class="flex justify-center py-s-4 text-teal-600" role="status">
        <x-icon name="loader-circle" :size="32" class="animate-spin motion-reduce:animate-none" :label="__('driver.loading')" />
    </div>

    {{-- A place came free for this driver --}}
    <template x-if="item.place?.status === 'offered'">
        <div class="flex flex-col gap-s-4 rounded-md bg-amber-100 p-s-5 text-navy-900" data-offer>
            <p class="flex items-center gap-s-2 text-lg font-semibold"><x-icon name="hourglass" :size="24" /><span x-text="@js(__('driver.load.answer_by')).replace(':time', clock(item.place.answer_by))"></span></p>
            <x-driver.button x-on:click="take()" data-take>{{ __('driver.load.take') }}</x-driver.button>
            <x-driver.button variant="ghost" x-on:click="stopWaiting()" data-decline>{{ __('driver.load.decline') }}</x-driver.button>
        </div>
    </template>

    <template x-if="item.place?.status === 'waiting'">
        <div class="{{ $card }}" data-waiting>
            <p class="text-lg font-semibold">{{ __('driver.load.waiting') }}</p>
            <p class="text-md"><span x-text="@js(__('driver.load.position')).replace(':position', item.place.position)"></span>. {{ __('driver.load.wait_text') }}</p>
            <x-driver.button variant="ghost" x-on:click="stopWaiting()" data-stop>{{ __('driver.load.stop_waiting') }}</x-driver.button>
        </div>
    </template>

    <p x-show="item.place?.status === 'expired' && ['open', 'full'].includes(item.state)" class="rounded-md bg-surface p-s-5 text-md" data-expired>{{ __('driver.load.expired') }}</p>

    <template x-if="item.place?.status === 'taken'">
        <x-driver.button x-on:click="show('trip')" data-open-trip>{{ __('driver.load.open_trip') }}</x-driver.button>
    </template>

    <p x-show="item.state === 'closed' || item.state === 'cancelled'" class="rounded-md bg-surface p-s-5 text-md font-semibold" data-over
        x-text="item.state === 'cancelled' ? @js(__('driver.load.cancelled')) : @js(__('driver.load.closed'))"></p>

    {{-- Why not, with the way to put it right --}}
    <template x-if="hasNoPlace(item) && item.refusal">
        <div class="flex flex-col gap-s-4 rounded-md bg-amber-100 p-s-5 text-navy-900" x-bind:data-refusal="item.refusal.reason">
            <p class="text-md font-semibold" x-text="item.refusal.message"></p>
            <x-driver.button x-show="item.refusal.reason === 'not_available'" x-on:click="becomeAvailable()" data-available-now>{{ __('driver.load.fix_available') }}</x-driver.button>
            <x-driver.button x-show="['wrong_product', 'wrong_country'].includes(item.refusal.reason)" variant="secondary" x-on:click="openStep('work')">{{ __('driver.load.fix_work') }}</x-driver.button>
            <p x-show="item.refusal.reason === 'not_yet'" class="text-md">{{ __('loyalty.app.not_yet') }}</p>
            <x-driver.button x-show="item.refusal.reason === 'busy'" variant="secondary" x-on:click="show('trip')">{{ __('driver.load.open_trip') }}</x-driver.button>
        </div>
    </template>

    <template x-if="hasNoPlace(item) && item.refusal === null && item.state === 'open'">
        <div>
            <x-driver.button x-show="sure !== 'take'" x-on:click="sure = 'take'" data-take>{{ __('driver.load.take') }}</x-driver.button>
            <div x-show="sure === 'take'" class="{{ $card }}" role="group" aria-labelledby="d-sure" data-sure>
                <p id="d-sure" class="text-lg font-semibold">{{ __('driver.load.sure') }}</p>
                <p class="text-md">{{ __('driver.load.sure_text') }}</p>
                <x-driver.button x-on:click="take()" data-yes>{{ __('driver.load.yes') }}</x-driver.button>
                <x-driver.button variant="ghost" x-on:click="sure = ''">{{ __('driver.back') }}</x-driver.button>
            </div>
        </div>
    </template>

    <template x-if="hasNoPlace(item) && item.refusal === null && item.state === 'full'">
        <div class="flex flex-col gap-s-3">
            <x-driver.button variant="secondary" x-on:click="waitForPlace()" data-wait>{{ __('driver.load.wait') }}</x-driver.button>
            <p class="text-md text-ink-muted">{{ __('driver.load.wait_text') }}</p>
        </div>
    </template>
</section>
