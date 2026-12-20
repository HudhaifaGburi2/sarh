<?php

namespace App\Livewire;

use App\Models\PackingType;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The category page's grade grid with its filter bar (x-filter-bar): chips for standard,
 * packing and origin, a sort and a result count, kept in the query string. A category
 * holds a dozen grades at most, so they are loaded once and filtered in memory.
 * Within a facet the chips are alternatives (OR); across facets they all apply (AND).
 *
 * @phpstan-type Facet array{key: string, label: string, ltr: bool, count: int, active: bool}
 */
class CategoryGrades extends Component
{
    public const FACETS = ['standard', 'packing', 'origin'];

    public const SORTS = ['featured', 'name', 'moq'];

    #[Locked]
    public int $categoryId;

    /** Staff previewing drafts see unpublished grades too. */
    #[Locked]
    public bool $includeDrafts = false;

    /** @var list<string> */
    #[Url(except: [])]
    public array $standard = [];

    /** @var list<string> */
    #[Url(except: [])]
    public array $packing = [];

    /** @var list<string> */
    #[Url(except: [])]
    public array $origin = [];

    #[Url(except: 'featured')]
    public string $sort = 'featured';

    public function mount(ProductCategory $category, bool $includeDrafts = false): void
    {
        $this->categoryId = $category->getKey();
        $this->includeDrafts = $includeDrafts;
    }

    public function toggle(string $facet, string $value): void
    {
        if (! in_array($facet, self::FACETS, true)) {
            return;
        }

        $selected = $this->{$facet};
        $this->{$facet} = in_array($value, $selected, true)
            ? array_values(array_diff($selected, [$value]))
            : [...$selected, $value];
    }

    public function clear(): void
    {
        $this->reset('standard', 'packing', 'origin');
    }

    public function updatedSort(string $value): void
    {
        if (! in_array($value, self::SORTS, true)) {
            $this->sort = 'featured';
        }
    }

    /** @return Collection<int, Product> */
    #[Computed]
    public function grades(): Collection
    {
        return Product::query()
            ->where('category_id', $this->categoryId)
            ->when(! $this->includeDrafts, fn ($query) => $query->where('is_published', true))
            ->forCards()
            ->ordered()
            ->get()
            ->toBase();
    }

    public function render(): View
    {
        $grades = $this->grades();
        $selected = $this->selected();
        $results = $grades->filter(fn (Product $grade): bool => $this->matches($grade, $selected))->values();

        return view('livewire.category-grades', [
            'facets' => $this->facets($grades, $selected),
            'grades' => $this->sorted($results),
            'total' => $grades->count(),
            'filtered' => array_filter($selected) !== [],
        ]);
    }

    /** @return array<string, list<string>> the active chips, only those that still exist */
    private function selected(): array
    {
        return [
            'standard' => array_values(array_filter($this->standard, 'is_string')),
            'packing' => array_values(array_filter($this->packing, 'is_string')),
            'origin' => array_values(array_filter($this->origin, 'is_string')),
        ];
    }

    /** @return array<string, list<string>> facet => the grade's keys */
    private function keysOf(Product $grade): array
    {
        $origin = $grade->getTranslation('origin', 'en', false) ?: $grade->getTranslation('origin', 'ar', false);

        return [
            'standard' => filled($grade->standard) ? [Str::slug((string) $grade->standard)] : [],
            'packing' => $grade->packing_options ?? [],
            'origin' => filled($origin) ? [Str::slug((string) $origin)] : [],
        ];
    }

    /** @param array<string, list<string>> $selected */
    private function matches(Product $grade, array $selected, ?string $except = null): bool
    {
        $keys = $this->keysOf($grade);

        foreach ($selected as $facet => $values) {
            if ($facet === $except || $values === []) {
                continue;
            }

            if (array_intersect($keys[$facet], $values) === []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Chips per facet, in first-seen order (packing in the admin's order). A facet with
     * fewer than two values has nothing to choose between and is left out.
     *
     * @param  Collection<int, Product>  $grades
     * @param  array<string, list<string>>  $selected
     * @return array<string, list<Facet>>
     */
    private function facets(Collection $grades, array $selected): array
    {
        $labels = ['standard' => [], 'packing' => [], 'origin' => []];

        foreach ($grades as $grade) {
            $keys = $this->keysOf($grade);
            foreach ($keys['standard'] as $key) {
                $labels['standard'][$key] ??= (string) $grade->standard;
            }
            foreach ($keys['origin'] as $key) {
                $labels['origin'][$key] ??= (string) $grade->localized('origin');
            }
            foreach ($keys['packing'] as $key) {
                $labels['packing'][$key] ??= '';
            }
        }

        $packingTypes = PackingType::byKey();
        $labels['packing'] = $packingTypes
            ->filter(fn (PackingType $type): bool => array_key_exists($type->key, $labels['packing']))
            ->mapWithKeys(fn (PackingType $type): array => [$type->key => (string) $type->localized('name')])
            ->all();

        $facets = [];
        foreach ($labels as $facet => $values) {
            if (count($values) < 2) {
                continue;
            }

            foreach ($values as $key => $label) {
                $facets[$facet][] = [
                    'key' => (string) $key,
                    'label' => $label,
                    'ltr' => $facet === 'standard',
                    'count' => $grades->filter(fn (Product $grade): bool => in_array((string) $key, $this->keysOf($grade)[$facet], true)
                        && $this->matches($grade, $selected, except: $facet))->count(),
                    'active' => in_array((string) $key, $selected[$facet], true),
                ];
            }
        }

        return $facets;
    }

    /**
     * @param  Collection<int, Product>  $grades
     * @return Collection<int, Product>
     */
    private function sorted(Collection $grades): Collection
    {
        return match ($this->sort) {
            'name' => $grades->sortBy(fn (Product $grade): string => (string) $grade->localized('name'), SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'moq' => $grades->sortBy(fn (Product $grade): float => (float) $grade->min_order_mt)->values(),
            default => $grades->sortByDesc(fn (Product $grade): int => (int) $grade->is_featured)->values(),
        };
    }
}
