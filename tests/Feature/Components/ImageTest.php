<?php

use App\Support\Images\ResponsiveImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

it('reads responsive sources from the manifest', function () {
    $image = ResponsiveImage::fromManifest('placeholder-horizon');

    expect($image->width)->toBe(2400)
        ->and($image->height)->toBe(1600)
        ->and(array_keys($image->sources))->toBe(['image/avif', 'image/webp'])
        ->and($image->srcset)->toContain(' 480w')
        ->and($image->src)->toEndWith('.jpg')
        ->and($image->placeholder)->toStartWith('data:image/webp;base64,');
});

it('renders a lazy picture with sources, sizes, dimensions and a placeholder', function () {
    $this->blade('<x-image image="placeholder-horizon" alt="Horizon" sizes="50vw" />')
        ->assertSee('<source type="image/avif"', false)
        ->assertSee('<source type="image/webp"', false)
        ->assertSee('loading="lazy"', false)
        ->assertSee('width="2400"', false)
        ->assertSee('height="1600"', false)
        ->assertSee('alt="Horizon"', false)
        ->assertSee('sizes="50vw"', false)
        ->assertSee('aspect-ratio: 2400 / 1600', false)
        ->assertSee('data:image/webp;base64,', false)
        ->assertDontSee('fetchpriority', false);
});

it('loads the LCP image eagerly with high priority and no fade', function () {
    $this->blade('<x-image image="placeholder-sulfur" alt="" ratio="4/5" priority />')
        ->assertSee('loading="eager"', false)
        ->assertSee('fetchpriority="high"', false)
        ->assertSee('aspect-ratio: 4 / 5', false)
        ->assertDontSee('x-data="lazyImage"', false);
});

it('fails clearly for an image that was never built', function () {
    ResponsiveImage::fromManifest('missing-image');
})->throws(InvalidArgumentException::class, 'sarh:images');

it('builds AVIF, WebP and JPEG versions with a manifest entry', function () {
    $dir = sys_get_temp_dir().'/sarh-images-'.Str::random(8);
    File::ensureDirectoryExists("{$dir}/source");
    $canvas = imagecreatetruecolor(1200, 800);
    imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 14, 42, 59));
    imagejpeg($canvas, "{$dir}/source/test-photo.jpg");

    $this->artisan('sarh:images', [
        '--source' => "{$dir}/source",
        '--output' => "{$dir}/out",
        '--manifest' => "{$dir}/manifest.json",
        '--widths' => '480,768,2560',
    ])->assertSuccessful();

    $entry = json_decode((string) file_get_contents("{$dir}/manifest.json"), true)['test-photo'];

    expect($entry['width'])->toBe(1200)
        ->and(array_column($entry['formats']['avif'], 'width'))->toBe([480, 768, 1200])
        ->and(array_keys($entry['formats']))->toBe(['avif', 'webp', 'jpeg'])
        ->and(File::files("{$dir}/out"))->toHaveCount(9)
        ->and($entry['placeholder'])->toStartWith('data:image/webp;base64,');

    File::deleteDirectory($dir);
});
