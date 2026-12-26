{{--
    The door of the accounts (ADR 0031): the form in the middle of attention, and beside it who the page is for, so nobody
    has to guess. On phones the form comes first. The aside slot replaces that list; aside="none" leaves one column.
--}}
@props(['title', 'lead' => null, 'aside' => 'who', 'chosen' => null, 'user' => null])
@php($kinds = array_filter(\App\Partners\AccountKind::offered(), fn ($kind) => $kind->company() !== null))
<x-section theme="light" padding="none" class="min-h-[70svh] pt-s-5 pb-s-8 tablet:pt-s-7 tablet:pb-s-9">
    <x-container size="wide">
        <div @class(['mx-auto grid overflow-hidden rounded-lg border border-border bg-surface shadow-2', 'max-w-5xl lg:grid-cols-[1.25fr_1fr]' => $aside === 'who', 'max-w-3xl' => $aside !== 'who']) data-account-door>
            <div class="flex min-w-0 flex-col gap-s-5 p-s-5 tablet:p-s-7">
                <div class="flex flex-col gap-s-2">
                    <div class="flex items-start justify-between gap-s-4">
                        <x-heading :level="1" class="text-h2!">{{ $title }}</x-heading>
                        @if ($user)
                            <form method="post" action="{{ route('account.sign-out') }}" class="shrink-0">
                                @csrf
                                <button type="submit" class="link min-h-11 text-sm font-semibold" data-sign-out>{{ __('account.sign_out') }}</button>
                            </form>
                        @endif
                    </div>
                    @if ($lead)
                        <p class="max-w-text text-ink-muted">{{ $lead }}</p>
                    @endif
                </div>
                {{ $slot }}
            </div>
            @if ($aside === 'who')
                <aside class="theme-dark flex flex-col gap-s-5 bg-navy-900 p-s-5 text-ink tablet:p-s-7" aria-labelledby="who-title" data-who>
                    <x-heading :level="2" :display="false" id="who-title" class="text-h4!">{{ __('register.who.title') }}</x-heading>
                    <ul class="flex flex-col gap-s-2">
                        @foreach ($kinds as $kind)
                            <li>
                                {{-- A full load: the page of a factory may ask where the phone is, and that right comes with the page. --}}
                                <a href="{{ route('account.register', ['as' => $kind->value]) }}" data-kind="{{ $kind->value }}"
                                    class="flex min-h-11 items-start gap-s-3 rounded-sm p-s-2 -mx-s-2 transition-colors duration-(--dur-2) hover:bg-navy-800">
                                    <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-sm bg-navy-800 text-amber-400"><x-icon :name="$kind->icon()" :size="20" /></span>
                                    <span class="flex flex-col">
                                        <span class="font-semibold">{{ $kind->label() }}</span>
                                        <span class="text-sm text-ink-muted">{{ $kind->text() }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if (config('sarh.features.driver_app'))
                        <div class="mt-auto flex flex-wrap items-center gap-x-s-3 border-t border-navy-700 pt-s-4 text-sm">
                            <span class="text-ink-muted">{{ __('register.who.driver') }}</span>
                            <a href="{{ route('driver.app', app()->getLocale() === 'ar' ? null : 'en') }}" class="inline-flex min-h-11 items-center font-semibold text-link" data-driver-app>{{ __('register.who.driver_open') }}</a>
                        </div>
                    @endif
                </aside>
            @endif
        </div>
    </x-container>
</x-section>
