<?php

use App\Support\DialCodes;

it('links the label, hint and error to the input', function () {
    $this->withViewErrors(['company' => 'Enter your company name.'])
        ->blade('<x-input name="company" label="Company" hint="As registered" required />')
        ->assertSee('<label for="f-company"', false)
        ->assertSee('id="f-company"', false)
        ->assertSee('aria-describedby="f-company-hint f-company-error"', false)
        ->assertSee('aria-invalid="true"', false)
        ->assertSee(' required ', false)
        ->assertSee('Enter your company name.');
});

it('leaves the value to Livewire when wire:model is used', function () {
    $this->blade('<x-input name="email" type="email" wire:model.blur="email" value="x@example.test" />')
        ->assertSee('wire:model.blur="email"', false)
        ->assertDontSee('value="x@example.test"', false);
});

it('marks the chosen select option and adds an empty first option', function () {
    $this->blade('<x-select name="incoterm" label="Incoterm" :options="[\'FOB\' => \'FOB\', \'CIF\' => \'CIF\']" value="CIF" />')
        ->assertSee('<option value="" >', false)
        ->assertSee('<option value="CIF" selected>', false);
});

it('keeps phone numbers left to right with a telephone keyboard', function () {
    $this->blade('<x-phone-input name="phone" label="WhatsApp" required />')
        ->assertSee('type="tel"', false)
        ->assertSee('inputmode="tel"', false)
        ->assertSee('autocomplete="tel"', false)
        ->assertSee('dir="ltr"', false)
        ->assertSee('aria-describedby="f-phone-hint f-phone-error"', false);
});

it('offers every country with its code, its flag and the names that find it', function () {
    app()->setLocale('ar');
    $options = collect(DialCodes::options())->keyBy(0);

    expect($options->count())->toBeGreaterThan(230)
        ->and($options['IRQ'])->toBe(['IRQ', 'iq', 'العراق', '+964', 1, 'العراق iraq كردستان كوردستان iq irq'])
        ->and($options['JOR'][3])->toBe('+962')
        // Several countries share +1: a whole number is the main one's, unless another was chosen.
        ->and([$options['USA'][3], $options['USA'][4], $options['CAN'][3], $options['CAN'][4]])->toBe(['+1', 1, '+1', 0])
        ->and($options['ARE'][5])->toContain('uae')
        ->and(collect(DialCodes::FIRST)->diff($options->keys()))->toBeEmpty()
        ->and($options->reject(fn (array $option): bool => is_file(public_path("images/flags/{$option[1]}.webp"))))->toBeEmpty();
});

it('gives one number to a form without a Livewire property', function () {
    $this->blade('<x-phone-input name="phone" value="+962791234567" />')
        ->assertSee('<input type="hidden" name="phone" x-ref="value" value="+962791234567">', false);
});

it('sends the unit with the quantity', function () {
    $this->blade('<x-number-unit name="qty" label="Quantity" />')
        ->assertSee('<input type="hidden" name="qty_unit" value="mt">', false);

    $this->blade('<x-number-unit name="qty" label="Quantity" :units="[\'mt\' => \'MT\', \'drums\' => \'drums\']" unit="drums" />')
        ->assertSee('id="f-qty-unit" name="qty_unit"', false)
        ->assertSee('<option value="drums" selected>', false);
});

it('takes a quantity typed with Arabic digits, which a number field swallows', function () {
    $this->blade('<x-number-unit name="qty" label="Quantity" />')
        ->assertSee('type="text"', false)
        ->assertSee('inputmode="decimal"', false)
        ->assertDontSee('type="number"', false);
});

it('renders radio tiles, or checkboxes when multiple', function () {
    $this->blade('<x-radio-tiles name="packing" legend="Packing" :options="[\'drums\' => \'Drums\', \'bulk\' => \'Bulk\']" value="bulk" />')
        ->assertSee('<legend', false)
        ->assertSee('type="radio"', false)
        ->assertSee('value="bulk"'."\n".'                    checked', false);

    $this->blade('<x-radio-tiles name="docs" :options="[\'coa\' => \'COA\', \'coo\' => \'COO\']" :value="[\'coa\', \'coo\']" multiple />')
        ->assertSee('type="checkbox"', false)
        ->assertSee('name="docs[]"', false);
});

it('shows a checkbox error to screen readers', function () {
    $this->withViewErrors(['consent' => 'We need your consent.'])
        ->blade('<x-checkbox name="consent" label="You may contact me" required />')
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('aria-live="polite"', false)
        ->assertSee('We need your consent.');
});
