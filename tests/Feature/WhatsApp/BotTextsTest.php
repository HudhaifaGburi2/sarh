<?php

use App\WhatsApp\Bot\Language;
use App\WhatsApp\Reply;
use App\WhatsApp\Template;
use Illuminate\Support\Arr;

it('has the same texts in Arabic and English', function () {
    $keys = fn (string $locale) => array_keys(Arr::dot(Arr::except(require lang_path("{$locale}/bot.php"), 'words')));
    expect($keys('ar'))->toEqualCanonicalizing($keys('en'));
});

it('fits WhatsApp\'s limits', function (string $locale) {
    $texts = require lang_path("{$locale}/bot.php");
    foreach ([...$texts['buttons'], ...$texts['families'], $texts['help']['open']] as $title) {
        expect(mb_strlen($title))->toBeLessThanOrEqual(Reply::BUTTON, $title);
    }
    foreach ([...$texts['rows'], ...$texts['papers'], $texts['more_rows'], $texts['all_products'], $texts['buttons']['not_now'], $texts['factory']['done']] as $title) {
        expect(mb_strlen($title))->toBeLessThanOrEqual(Reply::ROW, $title);
    }
    expect(mb_strlen("{$texts['welcome']}\n\n{$texts['guide']['offer']}\n\n{$texts['factory']['offer']}\n\n{$texts['other_language']}"))->toBeLessThanOrEqual(Reply::TEXT);
    expect(mb_strlen($texts['form']))->toBeLessThanOrEqual(Reply::TEXT);
    expect(mb_strlen($texts['is_form']))->toBeLessThanOrEqual(Reply::TEXT);
    // What ends a registration or a request, with the account and the code below it.
    foreach ([$texts['submitted'], $texts['read_by_staff'], $texts['quote']['sent'], $texts['factory']['sent']] as $end) {
        expect(mb_strlen("{$end}\n\n{$texts['code']['ready']}"))->toBeLessThanOrEqual(Reply::TEXT - 120);
    }

    // A template: at most 1024, no {{n}} at either end, and an example for each.
    foreach (Template::cases() as $template) {
        $body = $template->body($locale);
        expect(mb_strlen($body))->toBeLessThanOrEqual(1024)->and($body)->not->toStartWith('{{')->not->toEndWith('}}')
            ->and($template->examples($locale))->toHaveCount(substr_count($body, '{{'));
    }
})->with(['ar', 'en']);

it('cuts what is too long instead of being refused', function () {
    $long = str_repeat('ا', 5000);
    $buttons = Reply::text($long)->buttons(['a' => $long, 'b' => 'b', 'c' => 'c', 'd' => 'd'])->toMeta()['interactive'];
    expect(mb_strlen($buttons['body']['text']))->toBeLessThanOrEqual(1024)->and($buttons['action']['buttons'])->toHaveCount(3)
        ->and(mb_strlen($buttons['action']['buttons'][0]['reply']['title']))->toBe(20);
    $rows = Reply::text('x')->list('open', array_fill_keys(range(1, 12), [$long, $long]))->toMeta()['interactive']['action']['sections'][0]['rows'];
    expect($rows)->toHaveCount(10)->and(mb_strlen($rows[0]['title']))->toBe(24)->and(mb_strlen($rows[0]['description']))->toBe(72);
    $template = Template::SentBack->toMeta(["a\n\n b", ''], 'ar')['template'];
    expect(array_column($template['components'][0]['parameters'], 'text'))->toBe(['a b', '-']);
});

// The languages of buyers only (ADR 0023) -------------------------------------------

it('says the same in every language of the buyers', function (string $language) {
    $files = array_map(basename(...), glob(lang_path('zh/*.php')));
    expect(array_map(basename(...), glob(lang_path("{$language}/*.php"))))->toBe($files);

    foreach ($files as $file) {
        $ours = Arr::dot(Arr::except(require lang_path("{$language}/{$file}"), 'words'));
        $english = Arr::dot(require lang_path("en/{$file}"));
        // The welcome of Iraq has more in it, and Kurdish is spoken there (ADR 0034).
        $iraq = $language === 'ckb' && $file === 'bot.php' ? ['other_language', 'buttons.register', 'factory.offer', 'guide.offer'] : [];
        expect(array_values(array_diff(array_keys($ours), $iraq)))->toEqualCanonicalizing(array_keys(Arr::dot(Arr::except(require lang_path("zh/{$file}"), 'words'))));

        foreach ($ours as $key => $text) {
            $values = function (string $text): array {
                preg_match_all('/:[a-z]+/', $text, $found);

                return collect($found[0])->sort()->values()->all();
            };
            expect($english)->toHaveKey($key)->and($values($text))->toBe($values($english[$key]), "{$language} {$file} {$key}")->and($text)->not->toBe('');
        }
    }
})->with(array_values(array_diff(array_keys(Language::ALL), ['ar', 'en'])));

it('fits WhatsApp\'s limits in every language of the buyers', function (string $language) {
    $texts = require lang_path("{$language}/bot.php");

    foreach ([...$texts['buttons'], ...$texts['families'], $texts['help']['buyer']['open']] as $title) {
        expect(mb_strlen($title))->toBeLessThanOrEqual(Reply::BUTTON, $title);
    }
    foreach ([$texts['quote']['more'], $texts['quote']['any_grade'], ...Arr::only($texts['buttons'], ['requests', 'quote', 'sales'])] as $title) {
        expect(mb_strlen($title))->toBeLessThanOrEqual(Reply::ROW, $title);
    }
    expect(mb_strlen($texts['welcome']))->toBeLessThanOrEqual(Reply::TEXT)
        ->and(mb_strlen("{$texts['quote']['sent']}\n\n{$texts['code']['ready']}"))->toBeLessThanOrEqual(Reply::TEXT - 120);
})->with(array_values(array_diff(array_keys(Language::ALL), ['ar', 'en'])));
