{{--
    The grade's full specification, set like an inspection certificate: grade code and
    standard in the header, rows grouped (physical, thermal, composition, shipping), values
    left to right with their units, the test method, and the "typical values" note.
    Below 640px the method moves under the property so the table never scrolls sideways.
--}}
@props(['product'])
@php
    $groups = $product->specs->groupBy(fn ($spec) => $spec->definition->group->value);
    $order = array_map(fn ($case) => $case->value, \App\Enums\SpecGroup::cases());
    $groups = collect($order)->filter(fn ($group) => $groups->has($group))->mapWithKeys(fn ($group) => [$group => $groups[$group]]);
@endphp
@if ($product->specs->isNotEmpty())
    <div {{ $attributes->class('overflow-hidden rounded-md border border-border bg-surface shadow-1') }} data-spec-table>
        <div class="flex flex-col gap-s-5 border-b border-border p-s-6 sm:flex-row sm:items-end sm:justify-between sm:p-s-7">
            <div class="flex flex-col gap-s-2">
                <x-eyebrow>{{ __('catalogue.grade.specs_title') }}</x-eyebrow>
                <x-localized :text="$product->localized('name')" as="p" class="heading heading-sub text-h3" />
            </div>
            <div class="flex flex-col gap-s-1 sm:items-end">
                @if ($product->grade_code)
                    <bdi dir="ltr" class="text-h2 leading-none font-semibold text-ink">{{ $product->grade_code }}</bdi>
                @endif
                @if ($product->standard)
                    <bdi dir="ltr" class="text-sm text-ink-muted">{{ $product->standard }}</bdi>
                @endif
            </div>
        </div>
        <x-motif.horizon-rule dot="start" tone="muted" class="mx-s-6 -mt-px sm:mx-s-7" />

        <table class="w-full text-start text-sm">
            <caption class="sr-only">{{ __('catalogue.grade.specs_title') }}: {{ $product->localized('name') }}</caption>
            <thead class="text-xs text-ink-muted">
                <tr>
                    <th scope="col" class="px-s-6 py-s-3 text-start font-medium sm:ps-s-7">{{ __('catalogue.grade.property') }}</th>
                    <th scope="col" class="px-s-4 py-s-3 text-start font-medium">{{ __('catalogue.grade.value') }}</th>
                    <th scope="col" class="hidden px-s-6 py-s-3 text-start font-medium sm:table-cell sm:pe-s-7">{{ __('catalogue.grade.method') }}</th>
                </tr>
            </thead>
            @foreach ($groups as $group => $specs)
                <tbody>
                    <tr>
                        <th scope="colgroup" colspan="3" class="border-y border-border bg-surface-alt px-s-6 py-s-2 text-start text-xs font-semibold text-ink sm:px-s-7">
                            {{ __('catalogue.spec_group.'.$group) }}
                        </th>
                    </tr>
                    @foreach ($specs as $spec)
                        <tr class="border-b border-border/60 last:border-b-0 even:bg-surface-alt/50">
                            <th scope="row" class="px-s-6 py-s-3 text-start align-top font-normal sm:ps-s-7">
                                <x-localized :text="$spec->definition->localized('label')->keepUnits()" />
                                @if ($spec->definition->test_method)
                                    <span class="mt-s-1 block text-2xs text-ink-muted sm:hidden"><bdi dir="ltr">{{ $spec->definition->test_method }}</bdi></span>
                                @endif
                            </th>
                            <td class="px-s-4 py-s-3 align-top font-semibold whitespace-nowrap">
                                @if ($spec->hasText())
                                    <x-localized :text="$spec->localized('value_text')" />
                                @else
                                    <bdi dir="ltr">{{ $spec->displayWithUnit() }}</bdi>
                                @endif
                                @if ($spec->is_typical)
                                    <span class="ms-s-1 rounded-xs border border-border px-s-1 text-2xs font-normal text-ink-muted">{{ __('catalogue.grade.typical') }}</span>
                                @endif
                            </td>
                            <td class="hidden px-s-6 py-s-3 align-top text-ink-muted sm:table-cell sm:pe-s-7">
                                @if ($spec->definition->test_method)
                                    <bdi dir="ltr">{{ $spec->definition->test_method }}</bdi>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>

        <p class="flex items-start gap-s-2 border-t border-border bg-surface-alt px-s-6 py-s-4 text-xs text-ink-muted sm:px-s-7">
            <x-icon name="info" :size="16" class="mt-0.5 shrink-0" />
            {{ __('catalogue.grade.specs_note') }}
        </p>
    </div>
@endif
