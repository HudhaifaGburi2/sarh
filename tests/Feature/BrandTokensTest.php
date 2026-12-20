<?php

use App\Support\BrandTokens;

it('reads brand colours from tokens.css', function () {
    expect(BrandTokens::get('navy-900'))->toBe('#0E2A3B')
        ->and(BrandTokens::get('--amber-500'))->toBe('#D9932B')
        ->and(BrandTokens::resolve('accent'))->toBe('#D9932B');
});

it('matches the brand kit base palette', function () {
    // Values from sarh-alofuq-brand-kit/BRAND-GUIDELINES.md, section 3.
    expect(BrandTokens::get('navy-900'))->toBe('#0E2A3B')   // horizon-navy
        ->and(BrandTokens::get('teal-600'))->toBe('#1F6F78')  // tigris-teal
        ->and(BrandTokens::get('teal-300'))->toBe('#5FB3B8')  // euphrates-teal
        ->and(BrandTokens::get('sand-50'))->toBe('#F6F1E8')   // dawn-sand
        ->and(BrandTokens::get('sand-200'))->toBe('#E9DFCD')  // mountain-sand
        ->and(BrandTokens::get('sulfur-400'))->toBe('#E8C547')
        ->and(BrandTokens::get('bitumen-950'))->toBe('#15171A');
});

it('fails loudly for unknown tokens', function () {
    BrandTokens::get('purple-500');
})->throws(RuntimeException::class);
