<?php

use App\Filament\Pages\ManageBotSettings;
use App\Settings\BotSettings;
use App\Support\MissingFiles;
use App\WhatsApp\Bot\Language;
use App\WhatsApp\GuideVideos;
use App\WhatsApp\Reply;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

// "How to order" for clients: a video in their language, the steps and the website (ADR 0033).

const READER = '919800000033';

beforeEach(function () {
    openWhatsAppBot();
    demoCatalogue();
    Storage::fake(GuideVideos::DISK);
});

/** @param list<string> $languages that have a video */
function guideVideos(array $languages): void
{
    $paths = [];

    foreach ($languages as $language) {
        Storage::disk(GuideVideos::DISK)->put($paths[$language] = GuideVideos::FOLDER."/{$language}.mp4", 'avc1');
    }

    botSettings(['guide_videos' => $paths]);
}

/** @return array<string, mixed> */
function guideIn(string $language, string $phone = READER): array
{
    taps("lang.{$language}", $phone);
    taps('guide.order', $phone);

    return collect(botSaid())->last();
}

function filmed(string $codec = 'h264'): UploadedFile
{
    return UploadedFile::fake()->createWithContent('guide.mp4', (string) file_get_contents(base_path("tests/Support/videos/{$codec}.mp4")))->mimeType('video/mp4');
}

it('shows the video of their language, the steps and the website', function (string $language) {
    guideVideos(array_keys(Language::ALL));
    $said = guideIn($language);
    $interactive = $said['raw']['interactive'];
    $site = url('/'.($language === 'ar' ? 'ar' : 'en').'/products');

    expect($interactive['header'])->toBe(['type' => 'video', 'video' => ['link' => Storage::disk(GuideVideos::DISK)->url("bot-guides/{$language}.mp4")]])
        ->and($said['text'])->toContain(__('bot.guide.steps', ['button' => __('bot.buttons.quote', [], $language)], $language))->toContain($site)
        ->not->toContain(__('bot.guide.in_english', [], $language))
        ->and(mb_strlen($said['text']))->toBeLessThan(Reply::TEXT)
        ->and($said['buttons'])->toBe(['buy.quote', 'lang.list', 'home']);
})->with(array_keys(Language::ALL));

it('shows the English video while a language has none, and says so', function () {
    guideVideos(['en', 'ar']);
    $said = guideIn('hi');
    expect($said['raw']['interactive']['header']['video']['link'])->toEndWith('/bot-guides/en.mp4')
        ->and($said['text'])->toContain(__('bot.guide.in_english', [], 'hi'))->toContain('ऑर्डर कैसे करें');
});

it('has the written steps when there is no video to show', function (array $videos, string $language) {
    guideVideos($videos);
    $said = guideIn($language);
    expect($said['raw']['interactive']['header']['type'])->toBe('image')->and($said['text'])->toContain(__('bot.guide.website', [], $language))
        ->not->toContain(__('bot.guide.in_english', [], $language));
})->with(['none at all' => [[], 'zh'], 'Arabic has none' => [['en'], 'ar'], 'Kurdish has none' => [['en', 'ar'], 'ckb'], 'only Arabic' => [['ar'], 'en']]);

it('does not send a video whose file is gone, and counts it as missing', function () {
    guideVideos(['en']);
    Storage::disk(GuideVideos::DISK)->delete('bot-guides/en.mp4');
    expect(guideIn('en')['raw']['interactive']['header']['type'])->toBe('image')
        ->and(MissingFiles::check()->where('kind', 'BotSettings: guide video')->sole())->id->toBe('en')->missing->toBeTrue();
});

it('opens from a word too, but not in the middle of a question', function () {
    writes('طريقة الطلب', '9647700000033');
    expect(botAnswer()['text'])->toStartWith('*طريقة الطلب*');
    writes('چۆن داوا بکەم', '9647500000033');
    expect(collect(botSaid())->last()['text'])->toStartWith('*چۆنیەتی داواکردن*');
    writes('How to order', READER);
    expect(collect(botSaid())->last()['text'])->toStartWith('*How to order*');

    // The request they had begun goes on.
    taps('buy.quote', READER);
    taps('guide.order', READER);
    writes('back', READER);
    writes('menu', READER);
    taps('quote.family:sulfur', READER);
    expect(collect(botSaid())->last()['text'])->not->toStartWith('*How to order*');
});

it('is uploaded, replaced and removed in the admin', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(operator('admin'));
    $page = fn () => Livewire::test(ManageBotSettings::class);

    $page()->fillForm(['guide_videos' => ['hi' => filmed()]])->call('save')->assertHasNoFormErrors();
    $first = GuideVideos::paths()['hi'];
    expect(GuideVideos::paths())->toHaveCount(1)->and($first)->toStartWith('bot-guides/');
    Storage::disk(GuideVideos::DISK)->assertExists($first);

    // Saving something else keeps it.
    $page()->fillForm(['support_hours' => 'كل يوم'])->call('save')->assertHasNoFormErrors();
    expect(GuideVideos::paths())->toBe(['hi' => $first]);

    $page()->set('data.guide_videos.hi', [])->set('data.guide_videos.hi.new', filmed())->call('save')->assertHasNoFormErrors();
    $second = GuideVideos::paths()['hi'];
    expect($second)->not->toBe($first);
    Storage::disk(GuideVideos::DISK)->assertMissing($first)->assertExists($second);

    $page()->fillForm(['guide_videos' => ['hi' => null]])->call('save')->assertHasNoFormErrors();
    expect(GuideVideos::paths())->toBe([])->and(app(BotSettings::class)->refresh()->guide_videos)->toBeArray();
    Storage::disk(GuideVideos::DISK)->assertMissing($second);
});

it('refuses what WhatsApp would not play', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(operator('admin'));

    foreach ([filmed('h265'), UploadedFile::fake()->create('guide.mp4', GuideVideos::MAX_KB + 1, 'video/mp4'), UploadedFile::fake()->image('guide.jpg')] as $file) {
        Livewire::test(ManageBotSettings::class)->fillForm(['guide_videos' => ['en' => $file]])->call('save')->assertHasFormErrors(['guide_videos.en']);
    }

    // H.265 is told in words, not as a wrong kind of file.
    Livewire::test(ManageBotSettings::class)->fillForm(['guide_videos' => ['en' => filmed('h265')]])->call('save')->assertSee(__('bot.admin.guide_codec'));

    expect(GuideVideos::paths())->toBe([])
        ->and(GuideVideos::isPlayable((string) filmed('h265')->getContent()))->toBeFalse()->and(GuideVideos::isPlayable((string) filmed()->getContent()))->toBeTrue();
});
