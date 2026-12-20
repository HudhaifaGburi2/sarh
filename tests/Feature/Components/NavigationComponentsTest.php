<?php

use Illuminate\Pagination\LengthAwarePaginator;

beforeEach(fn () => app()->setLocale('en'));

it('prints breadcrumbs with BreadcrumbList JSON-LD', function () {
    $view = $this->blade('<x-breadcrumbs :items="$items" />', ['items' => [
        ['label' => 'Products', 'url' => 'https://example.test/en/products'],
        ['label' => '60/70'],
    ]]);

    $view->assertSee('aria-current="page"', false)->assertSee('aria-label="Breadcrumb"', false);

    preg_match('#<script type="application/ld\+json">(.+?)</script>#s', (string) $view, $match);
    $data = json_decode($match[1], true);

    expect($data['@type'])->toBe('BreadcrumbList')
        ->and($data['itemListElement'])->toHaveCount(3)
        ->and($data['itemListElement'][0]['name'])->toBe('Home')
        ->and($data['itemListElement'][1])->toMatchArray(['position' => 2, 'name' => 'Products', 'item' => 'https://example.test/en/products'])
        ->and($data['itemListElement'][2])->toMatchArray(['position' => 3, 'name' => '60/70']);
});

it('paginates with previous, next, the current page and a summary', function () {
    $paginator = new LengthAwarePaginator(range(1, 10), 100, 10, 3, ['path' => 'https://example.test/items']);

    $this->blade('<x-pagination :paginator="$paginator" />', ['paginator' => $paginator])
        ->assertSee('href="https://example.test/items?page=2" rel="prev"', false)
        ->assertSee('href="https://example.test/items?page=4" rel="next"', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee('Showing 21 to 30 of 100')
        ->assertSee('…');
});

it('prints nothing when everything fits on one page', function () {
    $paginator = new LengthAwarePaginator(range(1, 3), 3, 10, 1);

    expect(trim((string) $this->blade('<x-pagination :paginator="$paginator" />', ['paginator' => $paginator])))->toBe('');
});
