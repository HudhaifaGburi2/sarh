<?php

use App\Filament\Pages\ManageSiteSettings;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Models\Page;
use App\Settings\SiteSettings;
use Filament\Facades\Filament;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('lets editors edit the pages but never add or delete one', function () {
    $page = Page::query()->where('slug', 'about')->firstOrFail();

    $this->actingAs(staff('editor'));
    $this->get(PageResource::getUrl('index'))->assertOk();
    $this->get(PageResource::getUrl('edit', ['record' => $page]))->assertOk();
    expect(PageResource::canCreate())->toBeFalse()
        ->and(PageResource::canDelete($page))->toBeFalse()
        ->and(PageResource::hasPage('create'))->toBeFalse();

    $this->actingAs(staff('sales'));
    $this->get(PageResource::getUrl('index'))->assertForbidden();
});

it('loads the blocks into the editor and saves them in the order shown', function () {
    $this->actingAs(staff('editor'));
    $page = Page::query()->where('slug', 'quality')->firstOrFail();
    $undoBuilder = Builder::fake();
    $undoRepeater = Repeater::fake();

    $editor = Livewire::test(EditPage::class, ['record' => $page->getRouteKey()]);
    expect($editor->get('data.blocks'))->toHaveCount($page->blocks()->count())
        ->and($editor->get('data.title'))->toBe(['ar' => 'الجودة', 'en' => 'Quality']);

    $editor->fillForm([
        'title' => ['ar' => 'الجودة والفحص', 'en' => 'Quality and inspection'],
        'blocks' => [
            ['type' => 'statement', 'data' => ['text' => ['ar' => 'نبيع وفق المواصفة', 'en' => 'We sell to a specification'], 'is_visible' => true]],
            ['type' => 'faq', 'data' => ['title' => ['ar' => '', 'en' => ''], 'is_visible' => false, 'items' => [
                ['question' => ['ar' => 'من يختار جهة الفحص؟', 'en' => 'Who picks the inspector?'], 'answer' => ['ar' => 'المشتري.', 'en' => 'The buyer.']],
            ]]],
        ],
    ])->call('save')->assertHasNoFormErrors();

    $undoBuilder();
    $undoRepeater();
    $page->refresh()->load('blocks');

    expect($page->getTranslation('title', 'en'))->toBe('Quality and inspection')
        ->and($page->blocks->map(fn ($block) => $block->type->value)->all())->toBe(['statement', 'faq'])
        ->and($page->blocks->pluck('is_visible')->all())->toBe([true, false])
        ->and($page->blocks[0]->data)->not->toHaveKey('is_visible')
        ->and($page->blocks[1]->data['items'][0]['question']['en'])->toBe('Who picks the inspector?');
});

it('asks for the Arabic text of required fields', function () {
    $this->actingAs(staff('editor'));
    $page = Page::query()->where('slug', 'quality')->firstOrFail();
    $undoBuilder = Builder::fake();

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->fillForm(['blocks' => [['type' => 'statement', 'data' => ['text' => ['ar' => '', 'en' => 'English only'], 'is_visible' => true]]]])
        ->call('save')
        ->assertHasFormErrors(['blocks.0.data.text.ar' => 'required']);

    $undoBuilder();
});

it('saves the company settings, with the figures and partners', function () {
    $owner = staff('admin');
    $owner->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($owner);
    $undoRepeater = Repeater::fake();

    Livewire::test(ManageSiteSettings::class)
        ->fillForm(['phone_e164' => '0770 123'])
        ->call('save')
        ->assertHasFormErrors(['phone_e164']);

    Livewire::test(ManageSiteSettings::class)
        ->fillForm([
            'phone_e164' => '+964 770 123 4567',
            'office_address' => ['ar' => 'الكرادة، بغداد', 'en' => 'Karrada, Baghdad'],
            'stats' => [['value' => '15', 'suffix' => '+', 'label' => ['ar' => 'عامًا في التجارة', 'en' => 'years of trading']]],
            'partners' => [['name' => 'Example Inspection Co.', 'url' => 'https://inspection.example.test']],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $undoRepeater();
    $settings = app(SiteSettings::class)->refresh();

    expect($settings->phone_e164)->toBe('+9647701234567')
        ->and($settings->address('en'))->toBe('Karrada, Baghdad')
        ->and($settings->statsFor('en'))->toBe([['value' => 15.0, 'decimals' => 0, 'suffix' => '+', 'label' => 'years of trading']])
        ->and($settings->partners[0]['name'])->toBe('Example Inspection Co.');
});

it('keeps the company settings to owners and admins', function () {
    $this->actingAs(staff('editor'));
    $this->get(ManageSiteSettings::getUrl())->assertForbidden();
});
