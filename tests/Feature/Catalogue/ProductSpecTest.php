<?php

use App\Models\ProductSpec;
use App\Models\SpecDefinition;

function spec(array $values, ?string $unit = '0.1 mm'): ProductSpec
{
    return ProductSpec::factory()
        ->for(SpecDefinition::factory()->state(['unit' => $unit]), 'definition')
        ->create($values + ['value_min' => null, 'value_max' => null]);
}

it('formats spec values for the table', function (array $values, string $expected) {
    expect(spec($values)->displayValue('en'))->toBe($expected);
})->with([
    'a range' => [['value_min' => 60, 'value_max' => 70], '60–70'],
    'a minimum' => [['value_min' => 100], '≥ 100'],
    'a maximum' => [['value_max' => 0.5], '≤ 0.5'],
    'a single value' => [['value_min' => 1.01, 'value_max' => 1.01], '1.01'],
    'trailing zeros trimmed' => [['value_min' => 99.5], '≥ 99.5'],
    'nothing' => [[], '—'],
]);

it('adds the unit, except to text values', function () {
    expect(spec(['value_min' => 60, 'value_max' => 70])->displayWithUnit('ar'))->toBe('60–70 0.1 mm')
        ->and(spec(['value_text' => ['ar' => 'أصفر لامع', 'en' => 'Bright yellow']], 'colour')->displayWithUnit('ar'))->toBe('أصفر لامع')
        ->and(spec(['value_text' => ['ar' => 'أصفر لامع', 'en' => 'Bright yellow']], 'colour')->displayWithUnit('en'))->toBe('Bright yellow')
        ->and(spec([], '°C')->displayWithUnit('en'))->toBe('—');
});
