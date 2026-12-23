{{-- Top of every page of a company's account: whose it is, its sections, and the way out. --}}
@props(['company', 'companies', 'page'])
<x-section theme="dark" padding="none" data-account-header>
    <x-container size="wide" class="flex flex-col gap-s-5 pt-[calc(var(--nav-h)+var(--s-6))]">
        <div class="flex flex-wrap items-end justify-between gap-s-4">
            <div class="flex min-w-0 flex-col gap-s-1">
                <p class="text-sm font-semibold text-amber-400">{{ $company->type->getLabel() }}</p>
                <h1 class="heading text-h3 wrap-anywhere"><bdi>{{ $company->name }}</bdi></h1>
            </div>
            <form method="post" action="{{ route('account.sign-out') }}">
                @csrf
                <x-button type="submit" variant="ghost" size="sm" data-sign-out>{{ __('account.sign_out') }}</x-button>
            </form>
        </div>
        @if ($companies->count() > 1)
            <nav aria-label="{{ __('partners.companies') }}" class="flex flex-wrap gap-s-2">
                @foreach ($companies as $other)
                    <a href="{{ route('account.page', [$other, \App\Partners\PartnerPage::of($other->type)[0]->value]) }}" @if ($other->is($company)) aria-current="true" @endif
                        class="inline-flex min-h-11 items-center rounded-pill border-[1.5px] border-navy-700 px-s-4 text-sm font-medium hover:border-sand-50 aria-[current=true]:border-sand-50 aria-[current=true]:bg-sand-50 aria-[current=true]:text-navy-900"><bdi>{{ $other->name }}</bdi></a>
                @endforeach
            </nav>
        @endif
        <nav aria-label="{{ __('partners.nav') }}" class="-mx-gutter overflow-x-auto px-gutter [scrollbar-width:none]">
            <ul class="flex gap-s-1">
                @foreach (\App\Partners\PartnerPage::of($company->type) as $item)
                    <li>
                        <a href="{{ route('account.page', [$company, $item->value]) }}" wire:navigate @if ($item === $page) aria-current="page" @endif data-page="{{ $item->value }}"
                            class="relative inline-flex min-h-12 items-center gap-s-2 px-s-3 text-sm font-semibold whitespace-nowrap text-ink-muted transition-colors sm:px-s-4 duration-(--dur-2) hover:text-ink aria-[current=page]:text-ink after:absolute after:inset-x-s-2 after:bottom-0 after:h-0.5 after:scale-x-0 after:bg-accent aria-[current=page]:after:scale-x-100">
                            <x-icon :name="$item->icon()" :size="18" class="max-sm:hidden" />{{ $item->label() }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    </x-container>
</x-section>
