<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * Public catalogue: /products, /products/{category}, /products/{category}/{grade}.
 * Visitors see published records only. Staff who can view the catalogue also see
 * drafts, with a banner and noindex, so new grades can be checked before publishing.
 */
class CatalogueController extends Controller
{
    public function index(): View
    {
        $categories = ProductCategory::query()
            ->published()
            ->ordered()
            ->forCards()
            ->get();

        // Its words and what stands under the cards, such as the photos from our sites, are in Admin › Pages.
        $page = Page::query()->published()->where('slug', 'products')->with(['blocks', 'media'])->first();

        return view('pages.products.index', ['categories' => $categories, 'page' => $page]);
    }

    public function category(string $category): View
    {
        $category = $this->findCategory($category);

        return view('pages.products.category', [
            'category' => $category,
            'preview' => ! $category->isOnSite(),
        ]);
    }

    public function grade(string $category, string $grade): View
    {
        $category = $this->findCategory($category);

        $product = $category->products()
            ->where('slug', $grade)
            ->when(! $this->staff(), fn (Builder $query) => $query->where('is_published', true))
            ->with(['media', 'specs'])
            ->firstOrFail()
            ->setRelation('category', $category);

        $related = $category->products()
            ->whereKeyNot($product->getKey())
            ->where('is_published', true)
            ->ordered()
            ->forCards()
            ->limit(3)
            ->get();

        return view('pages.products.grade', [
            'category' => $category,
            'product' => $product,
            'related' => $related,
            'preview' => ! $product->is_published || ! $category->isOnSite(),
        ]);
    }

    private function findCategory(string $slug): ProductCategory
    {
        return ProductCategory::query()
            ->where('slug', $slug)
            ->when(! $this->staff(), fn (Builder $query) => $query->published())
            ->with('media')
            ->firstOrFail();
    }

    /** Staff who may see drafts: anyone allowed to view the catalogue in the admin. */
    private function staff(): bool
    {
        return (bool) request()->user()?->can('viewAny', Product::class);
    }
}
