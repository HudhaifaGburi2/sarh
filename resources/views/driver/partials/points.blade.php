{{-- Points, the level and rewards (ADR 0017). Shown once the office has opened the program. --}}
<section data-view="points" class="flex flex-col gap-s-5">
    <h1 tabindex="-1" class="heading text-h2 outline-none" x-text="loyalty?.program ?? @js(__('loyalty.app.points'))"></h1>
    <div x-show="chosen" class="flex items-center gap-s-3 rounded-md bg-teal-100 p-s-5 text-lg font-semibold text-navy-900" role="status" data-chosen>
        <x-icon name="circle-check" :size="28" class="shrink-0 text-teal-700" />{{ __('loyalty.app.chosen') }}
    </div>

    <p x-show="!loyalty && !online" class="text-md">{{ __('driver.offline_start_text') }}</p>
    <div x-show="!loyalty && online" class="flex justify-center py-s-7 text-teal-600" role="status">
        <x-icon name="loader-circle" :size="32" class="animate-spin motion-reduce:animate-none" :label="__('driver.loading')" />
    </div>

    <template x-if="loyalty">
        <div class="flex flex-col gap-s-6">
            <div class="flex flex-col gap-s-4 rounded-md bg-navy-900 p-s-5 text-sand-50" data-standing x-bind:data-level="loyalty.level.number">
                <div class="grid grid-cols-2 gap-s-4">
                    <p><span class="block text-sm text-navy-300">{{ __('loyalty.app.points') }}</span><span class="block text-h2 font-semibold" x-text="loyalty.points" data-points></span></p>
                    <p><span class="block text-sm text-navy-300">{{ __('loyalty.app.level') }}</span><span class="block text-h2 font-semibold" x-text="loyalty.level.name"></span></p>
                </div>
                <div x-show="loyalty.next" class="h-2 overflow-hidden rounded-pill bg-navy-700" aria-hidden="true"><div class="h-full rounded-pill bg-accent" x-bind:style="{ width: `${loyalty.next?.percent ?? 0}%` }"></div></div>
                <p class="text-md">
                    <span class="block" x-text="@js(__('loyalty.app.trips')).replace(':trips', loyalty.trips)"></span>
                    <span class="block font-semibold" x-text="loyalty.next ? @js(__('loyalty.app.next')).replace(':left', loyalty.next.left).replace(':level', loyalty.next.name) : @js(__('loyalty.app.top'))"></span>
                </p>
                <p x-show="loyalty.held" x-text="loyalty.held" class="rounded-sm bg-sand-50 p-s-4 text-md text-navy-900" data-held></p>
                <ul x-show="loyalty.level.gains.length" class="flex flex-col gap-s-2 border-t border-navy-700 pt-s-3 text-md" aria-label="{{ __('loyalty.app.gains') }}">
                    <template x-for="gain in loyalty.level.gains" x-bind:key="gain"><li class="flex items-start gap-s-2"><x-icon name="check" :size="20" class="mt-1 shrink-0 text-amber-500" /><span x-text="gain"></span></li></template>
                </ul>
            </div>

            <div class="flex flex-col gap-s-4">
                <h2 class="text-lg font-semibold">{{ __('loyalty.app.rewards') }}</h2>
                <p x-show="!loyalty.rewards.length" class="text-md text-ink-muted" data-no-rewards>{{ __('loyalty.app.no_rewards') }}</p>
                <ul x-show="loyalty.rewards.length" class="flex flex-col gap-s-4">
                    <template x-for="reward in loyalty.rewards" x-bind:key="reward.id">
                        <li class="{{ $card }}" x-bind:data-reward="reward.id">
                            <div class="flex items-center gap-s-4">
                                <svg width="32" height="32" class="shrink-0 text-teal-600" aria-hidden="true"><use x-bind:href="`#i-${reward.icon}`" /></svg>
                                <div class="min-w-0 flex-1">
                                    <p class="text-md font-semibold" x-text="reward.name"></p>
                                    <p class="text-md"><span x-text="reward.points"></span><span x-show="reward.stock !== null" class="text-ink-muted"> · <span x-text="@js(__('loyalty.app.stock')).replace(':count', reward.stock)"></span></span></p>
                                    <p x-show="reward.missing" class="text-md text-ink-muted" x-text="reward.missing"></p>
                                </div>
                                <button type="button" x-show="!reward.missing && choosing !== reward.id" x-on:click="choosing = reward.id" x-bind:aria-label="`${@js(__('loyalty.app.choose'))}: ${reward.name}`" data-choose
                                    class="min-h-12 shrink-0 rounded-sm bg-accent px-s-5 text-md font-semibold text-navy-900 active:bg-accent-hover">{{ __('loyalty.app.choose') }}</button>
                            </div>
                            <div x-show="choosing === reward.id" class="flex flex-col gap-s-3 border-t border-border pt-s-4" role="group" x-bind:aria-label="reward.name" data-sure>
                                <p class="text-md" x-text="@js(__('loyalty.app.sure')).replace(':points', reward.points)"></p>
                                <x-driver.button x-on:click="choose(reward)" data-yes>{{ __('loyalty.app.yes') }}</x-driver.button>
                                <x-driver.button variant="ghost" x-on:click="choosing = null">{{ __('loyalty.app.no') }}</x-driver.button>
                            </div>
                        </li>
                    </template>
                </ul>
            </div>

            <div x-show="loyalty.requests.length" class="flex flex-col gap-s-4">
                <h2 class="text-lg font-semibold">{{ __('loyalty.app.requests') }}</h2>
                <ul class="flex flex-col gap-s-3">
                    <template x-for="request in loyalty.requests" x-bind:key="request.id">
                        <li class="{{ $card }}" x-bind:data-request="request.status.value">
                            <div>
                                <p class="text-md font-semibold" x-text="request.name"></p>
                                <p class="text-md" x-text="request.status.label"></p>
                                <p x-show="request.note" class="text-md" x-text="request.note"></p>
                                <p class="text-sm text-ink-muted"><span x-text="request.points"></span> · <span x-text="day(request.at)"></span></p>
                            </div>
                            <x-driver.button variant="ghost" x-show="request.can_cancel" x-on:click="callOff(request)" data-call-off>{{ __('loyalty.app.cancel') }}</x-driver.button>
                        </li>
                    </template>
                </ul>
            </div>

            <template x-if="loyalty.invite">
                <div class="{{ $card }}" data-invite>
                    <h2 class="text-lg font-semibold">{{ __('loyalty.app.invite') }}</h2>
                    <p class="text-md" x-text="@js(__('loyalty.app.invite_text')).replace(':points', loyalty.invite.points)"></p>
                    <a x-bind:href="inviteLink()" target="_blank" rel="noopener" class="flex min-h-14 items-center justify-center gap-s-3 rounded-sm bg-navy-900 px-s-5 text-md font-semibold text-sand-50 active:bg-navy-800"><x-icon name="whatsapp" :size="22" />{{ __('loyalty.app.invite_button') }}</a>
                </div>
            </template>

            <div class="flex flex-col gap-s-4">
                <h2 class="text-lg font-semibold">{{ __('loyalty.app.earn') }}</h2>
                <ul class="{{ $card }} text-md">
                    <template x-for="way in loyalty.earn" x-bind:key="way.reason"><li class="flex justify-between gap-s-4"><span x-text="way.text"></span><bdi dir="ltr" class="shrink-0 font-semibold" x-text="`+${way.points}`"></bdi></li></template>
                </ul>
            </div>

            <div class="flex flex-col gap-s-4">
                <h2 class="text-lg font-semibold">{{ __('loyalty.app.levels') }}</h2>
                <ul class="flex flex-col gap-s-3">
                    <template x-for="level in loyalty.levels" x-bind:key="level.number">
                        <li class="rounded-md border bg-surface p-s-4 text-md" x-bind:class="level.number === loyalty.level.number ? 'border-2 border-teal-600' : 'border-border'" x-bind:aria-current="level.number === loyalty.level.number">
                            <p class="flex justify-between gap-s-4"><span class="font-semibold" x-text="level.name"></span><span class="text-ink-muted" x-text="level.from"></span></p>
                            <template x-for="gain in level.gains" x-bind:key="gain"><p x-text="gain"></p></template>
                        </li>
                    </template>
                </ul>
            </div>

            <div class="flex flex-col gap-s-4">
                <h2 class="text-lg font-semibold">{{ __('loyalty.app.history') }}</h2>
                <p x-show="!loyalty.history.length" class="text-md text-ink-muted">{{ __('loyalty.app.no_history') }}</p>
                <ul x-show="loyalty.history.length" class="{{ $card }} text-md">
                    <template x-for="line in loyalty.history" x-bind:key="line.id">
                        <li class="flex justify-between gap-s-4" data-line>
                            <span class="min-w-0"><span class="block" x-text="line.text"></span><span class="block text-sm text-ink-muted"><span x-text="day(line.at)"></span><span x-show="line.about"> · <bdi class="inline-block" x-text="line.about"></bdi></span></span></span>
                            <bdi dir="ltr" class="shrink-0 font-semibold" x-bind:class="line.points > 0 ? 'text-teal-700' : 'text-ink'" x-text="(line.points > 0 ? '+' : '') + line.points"></bdi>
                        </li>
                    </template>
                </ul>
            </div>
        </div>
    </template>
</section>
