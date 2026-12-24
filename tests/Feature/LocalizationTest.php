<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

it('sends the root URL to the Arabic home page', function () {
    $this->get('/')->assertRedirect('/ar');
});

it('renders every site-map page in Arabic (RTL) and English (LTR)', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);
    $dir = $locale === 'ar' ? 'rtl' : 'ltr';
    $other = $locale === 'ar' ? 'en' : 'ar';

    foreach (sitePaths() as $path) {
        $url = rtrim("/{$locale}/{$path}", '/');

        $this->get($url)
            ->assertOk()
            ->assertSee("<html lang=\"{$locale}\" dir=\"{$dir}\">", false)
            ->assertSee('hreflang="x-default"', false)
            // The language switch keeps the same page.
            ->assertSee('href="'.url(rtrim("/{$other}/{$path}", '/')).'" hreflang="'.$other.'"', false);
    }
})->with(['ar', 'en']);

it('uses the Arabic lockup on /ar and the English lockup on /en', function (string $locale) {
    $this->refreshApplicationWithLocale($locale);

    $this->get("/{$locale}")->assertOk()->assertSee("horizontal-{$locale}-reverse", false);
})->with(['ar', 'en']);

it('returns 404 for a locale we do not support', function () {
    $this->get('/fr/about')->assertNotFound();
});

it('says what is wrong with a form in Arabic too', function () {
    $keys = fn (string $file): array => array_keys(Arr::dot(Arr::except(require $file, 'custom')));
    expect($keys(lang_path('ar/validation.php')))->toEqualCanonicalizing($keys(base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php')));

    app()->setLocale('ar');
    $errors = Validator::make(['weight' => 'x', 'name' => str_repeat('x', 9)], ['weight' => 'numeric', 'name' => 'max:5', 'day' => 'required'], attributes: ['weight' => 'الوزن', 'name' => 'الاسم', 'day' => 'اليوم'])->errors()->all();
    expect($errors)->toBe(['يجب أن يكون «الوزن» رقماً.', 'يجب ألا يزيد طول «الاسم» على 5 حرفاً.', 'هذا الحقل مطلوب: «اليوم».']);
    // Livewire fills in the name of its own field, such as "file".
    expect(trans('validation.uploaded', ['attribute' => 'file']))->not->toContain('file');
});
