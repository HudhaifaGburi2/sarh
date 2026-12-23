{{-- How a load stands for this driver, on its card and its page. Expects "item" in scope: a name of its own, because "load" is a method of the app. --}}
<span class="shrink-0 rounded-pill px-s-3 py-1 text-sm font-semibold" x-bind:data-chip="chip(item)"
    x-bind:class="{ free: 'bg-teal-100 text-teal-700', offered: 'bg-amber-500 text-navy-900', taken: 'bg-success text-white', waiting: 'bg-amber-100 text-navy-900' }[chip(item)] ?? 'bg-sand-200 text-ink'"
    x-text="{
        free: item.trucks_free === 1 ? @js(__('driver.load.last')) : @js(__('driver.load.free')).replace(':free', item.trucks_free).replace(':needed', item.trucks_needed),
        full: @js(__('driver.load.full')), closed: @js(\App\Enums\LoadStatus::Closed->getLabel()), cancelled: @js(\App\Enums\LoadStatus::Cancelled->getLabel()),
        waiting: @js(\App\Enums\PlaceStatus::Waiting->getLabel()), offered: @js(__('driver.load.offered')), taken: @js(__('driver.load.yours')),
    }[chip(item)]"></span>
