<?php

use App\Support\LocalizedText;

it('marks only fallback text with its language and direction', function () {
    expect((new LocalizedText('Bitumen', 'en'))->attributes())->toBe([])
        ->and((new LocalizedText('البيتومين', 'ar', isFallback: true))->attributes())->toBe(['lang' => 'ar', 'dir' => 'rtl'])
        ->and((new LocalizedText('<b>', 'en'))->toHtml())->toBe('&lt;b&gt;')
        ->and((new LocalizedText('  ', 'en'))->isEmpty())->toBeTrue();
});

it('keeps a number and its unit on one line', function (string $text, string $expected) {
    $kept = (new LocalizedText($text, 'ar', isFallback: true))->keepUnits();

    expect($kept->text)->toBe($expected)
        ->and($kept->isFallback)->toBeTrue();
})->with([
    ['الاختراق عند 25 °م', "الاختراق عند 25\u{00A0}°م"],
    ['براميل 180 كغم', "براميل 180\u{00A0}كغم"],
    ['Jumbo bags, 1 MT', "Jumbo bags, 1\u{00A0}MT"],
    ['Purity 99 %', "Purity 99\u{00A0}%"],
    ['Bulk by road tanker', 'Bulk by road tanker'],
]);
