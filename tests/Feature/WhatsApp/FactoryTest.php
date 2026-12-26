<?php

/*
 * A factory registers in the chat (ADR 0031): only Iraqi numbers are told of it, and it opens nothing until staff
 * approve it.
 */

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Partners\ApproveCompany;

const FACTORY = '9647700000061';

beforeEach(function () {
    openWhatsAppBot();
    $this->grade = demoCatalogue();
    $this->category = $this->grade->category_id;
});

/** Up to the check. */
function describesFactory(int $category): void
{
    writes('مصنع', FACTORY);
    writes('مصنع تجريبي', FACTORY);
    taps("fac.supply:{$category}", FACTORY);
    taps('fac.done', FACTORY);
    taps('fac.governorate:nineveh', FACTORY);
    fromWhatsApp(['type' => 'location', 'location' => ['latitude' => 36.34, 'longitude' => 43.13]], FACTORY);
    writes('أحمد التجريبي', FACTORY);
}

it('is offered to Iraqi numbers only', function () {
    writes('هلا', FACTORY);
    expect(botAnswer()['text'])->toBe(welcomeText());
    writes('هلا', '963944000061');
    expect(botAnswer()['text'])->not->toContain(__('bot.factory.offer'));
    writes('مصنع', '963944000061');
    expect(botAnswer()['text'])->not->toContain(__('bot.factory.name'));
    taps('fac.start', '963944000061');
    expect(botAnswer()['text'])->not->toContain(__('bot.factory.name'));
});

it('asks one thing in each message, and registers the factory for staff to check', function () {
    writes('مصنع', FACTORY);
    expect(botAnswer())->text->toBe(__('bot.factory.name'))->buttons->toBe(['fac.back', 'home']);
    writes('مصنع تجريبي', FACTORY);
    expect(botAnswer())->text->toBe(__('bot.factory.supplies'))->buttons->toContain("fac.supply:{$this->category}")->not->toContain('fac.done');
    taps("fac.supply:{$this->category}", FACTORY);
    expect(botAnswer())->buttons->toContain('fac.done')->text->toContain($this->grade->category->localized('name', 'ar')->text);
    taps('fac.done', FACTORY);
    expect(botAnswer())->text->toBe(__('bot.factory.governorate'))->buttons->toContain('fac.governorate:nineveh');
    writes('الموصل', FACTORY);
    expect(botAnswer())->text->toBe(__('bot.factory.place'))->buttons->toBe(['fac.later', 'fac.back', 'home']);
    fromWhatsApp(['type' => 'location', 'location' => ['latitude' => 31.95, 'longitude' => 35.93]], FACTORY);
    expect(botAnswer()['text'])->toStartWith(__('bot.factory.place_outside'));
    fromWhatsApp(['type' => 'location', 'location' => ['latitude' => 36.34, 'longitude' => 43.13]], FACTORY);
    expect(botAnswer()['text'])->toBe(__('bot.factory.person'));
    writes('أحمد التجريبي', FACTORY);
    expect(botAnswer())->text->toContain('مصنع تجريبي')->toContain('نينوى')->toContain(__('bot.factory.consent'))->buttons->toBe(['fac.send', 'fac.back', 'fac.start'])
        ->and(Organization::query()->count())->toBe(0)->and(User::query()->count())->toBe(0);

    taps('fac.send', FACTORY);
    expect($sent = botAnswer()['text'])->toStartWith(__('bot.factory.sent'))->and(chatCode($sent))->not->toBe('');
    $factory = Organization::query()->sole();
    $site = $factory->sites()->sole();
    expect($factory)->type->toBe(OrganizationType::Manufacturer)->status->toBe(OrganizationStatus::Pending)->contact_phone_e164->toBe('+'.FACTORY)->contact_unproven->toBeFalse()
        ->and((float) $site->latitude)->toBe(36.34)->and($site->products()->count())->toBeGreaterThan(0)
        ->and(WhatsAppConversation::query()->sole()->state['factory'] ?? null)->toBeNull();

    writes('هلا', FACTORY);
    expect(botAnswer()['text'])->toBe(__('bot.factory.waiting'));
    app(ApproveCompany::class)($factory, staff());
    expect(botAnswer()['text'])->toBe(__('bot.factory.approved', ['name' => 'مصنع تجريبي']));
    writes('هلا', FACTORY);
    expect(botAnswer()['text'])->toContain(__('bot.buyer.partner', ['company' => 'مصنع تجريبي']));
});

it('understands several products in one message, and keeps the others in their words', function () {
    writes('مصنع', FACTORY);
    writes('مصنع تجريبي', FACTORY);
    writes('بيتومين و اسمنت', FACTORY);
    writes('بغداد', FACTORY);
    taps('fac.later', FACTORY);
    writes('أحمد التجريبي', FACTORY);
    taps('fac.send', FACTORY);
    $site = Organization::query()->sole()->sites()->sole();
    expect($site)->other_products->toBe('بيتومين و اسمنت')->latitude->toBeNull()->and($site->products()->count())->toBeGreaterThan(0);
});

it('goes back a question, and leaves everything on the way to the menu', function () {
    describesFactory($this->category);
    botSaid();
    taps('fac.back', FACTORY);
    expect(botAnswer()['text'])->toBe(__('bot.factory.person'));
    writes('رجوع', FACTORY);
    expect(botAnswer()['text'])->toBe(__('bot.factory.place'));
    foreach (range(1, 3) as $_) {
        writes('رجوع', FACTORY);
    }
    expect(collect(botSaid())->last()['text'])->toBe(__('bot.factory.name'));
    writes('رجوع', FACTORY);
    expect(botAnswer()['text'])->toBe(welcomeText());

    describesFactory($this->category);
    taps('buy.quote', FACTORY);
    expect(collect(botSaid())->last()['text'])->toBe(__('bot.quote.product'))->and(WhatsAppConversation::query()->sole()->state)->not->toHaveKey('factory');
    taps('fac.start', FACTORY);
    expect(WhatsAppConversation::query()->sole()->state)->not->toHaveKey('quote')->and(QuoteRequest::query()->count())->toBe(0);
});

it('does not keep what they are called in the log', function () {
    describesFactory($this->category);
    $kept = WhatsAppMessage::query()->pluck('body')->implode(' ');
    expect($kept)->not->toContain('مصنع تجريبي')->not->toContain('أحمد التجريبي');
});

it('corrects the same registration while it waits, and never makes two', function () {
    describesFactory($this->category);
    taps('fac.send', FACTORY);
    taps('fac.send', FACTORY);
    describesFactory($this->category);
    taps('fac.send', FACTORY);
    expect(Organization::query()->count())->toBe(1);
});
