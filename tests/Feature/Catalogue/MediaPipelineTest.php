<?php

use App\Models\Media;
use App\Models\Product;
use App\Support\Images\ImageRenditions;
use App\Support\Images\ImageSanitizer;
use Symfony\Component\Process\ExecutableFinder;
use Tests\Support\ExifJpeg;

beforeEach(function () {
    if (! ImageSanitizer::available()) {
        $this->markTestSkipped('The imagick extension is required for the photo pipeline.');
    }
});

function photo(int $width, int $height, int $orientation = 1): string
{
    return ExifJpeg::make(tempnam(sys_get_temp_dir(), 'photo').'.jpg', $width, $height, $orientation);
}

it('removes the location and applies the orientation before making renditions', function () {
    $source = photo(1200, 800, orientation: 6);
    expect(exif_read_data($source))->toHaveKey('GPSLatitude');

    /** @var Media $media */
    $media = Product::factory()->create()->addMedia($source)->toMediaCollection('gallery');
    $media->refresh();

    $exif = @exif_read_data($media->getPath()) ?: [];
    expect($exif)->not->toHaveKey('GPSLatitude')
        ->and($exif)->not->toHaveKey('GPSLatitudeRef')
        ->and($media->width())->toBe(800)
        ->and($media->height())->toBe(1200)
        ->and(getimagesize($media->getPath())[0])->toBe(800)
        ->and($media->getCustomProperty('placeholder'))->toStartWith('data:image/webp;base64,');
});

it('makes every rendition in AVIF, WebP and JPEG without upscaling', function () {
    /** @var Media $media */
    $media = Product::factory()->create()->addMedia(photo(1200, 800))->toMediaCollection('gallery');
    $media->refresh();

    foreach (ImageRenditions::WIDTHS as $size => $width) {
        foreach (array_keys(ImageRenditions::FORMATS) as $format) {
            $name = ImageRenditions::name($size, $format);
            expect($media->hasGeneratedConversion($name))->toBeTrue("{$name} was not generated");
            [$actualWidth, , $type] = getimagesize($media->getPath($name));
            expect($actualWidth)->toBe(min($width, 1200));
            expect(image_type_to_mime_type($type))->toBe($format === 'jpg' ? 'image/jpeg' : "image/{$format}");
        }
    }

    expect(array_slice(getimagesize($media->getPath('og')), 0, 2))->toBe([1200, 630]);
});

it('flags photos narrower than 2000px', function () {
    $product = Product::factory()->create();

    expect($product->addMedia(photo(1200, 800))->toMediaCollection('gallery')->refresh()->isLowResolution())->toBeTrue()
        ->and($product->addMedia(photo(2400, 1600))->toMediaCollection('gallery')->refresh()->isLowResolution())->toBeFalse();
});

it('converts HEIC photos to JPEG', function () {
    $heic = new Imagick;
    $heic->newImage(640, 480, 'orange');
    $heic->setImageFormat('heic');
    try {
        $blob = $heic->getImageBlob();
    } catch (ImagickException) {
        $blob = '';
    }
    // Some builds (Ubuntu's, for one) read HEIC but return an empty blob when writing it.
    if ($blob === '') {
        $this->markTestSkipped('This ImageMagick cannot write HEIC, so no test photo can be made.');
    }
    $path = tempnam(sys_get_temp_dir(), 'phone').'.heic';
    file_put_contents($path, $blob);

    $media = Product::factory()->create()->addMedia($path)->toMediaCollection('gallery')->refresh();

    expect($media->mime_type)->toBe('image/jpeg')
        ->and($media->file_name)->toEndWith('.jpg')
        ->and(is_file($media->getPath()))->toBeTrue()
        ->and($media->hasGeneratedConversion('card-avif'))->toBeTrue();
});

it('leaves documents alone', function () {
    $pdf = tempnam(sys_get_temp_dir(), 'sheet').'.pdf';
    file_put_contents($pdf, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

    $media = Product::factory()->create()->addMedia($pdf)->toMediaCollection('spec_sheet')->refresh();

    expect($media->mime_type)->toBe('application/pdf')
        ->and($media->getCustomProperty('width'))->toBeNull()
        ->and($media->generated_conversions)->toBeEmpty();
});

it('builds srcsets from the renditions, capped at the original width', function () {
    /** @var Media $media */
    $media = Product::factory()->create()->addMedia(photo(1200, 800))->toMediaCollection('gallery')->refresh();

    $image = $media->responsiveImage();

    expect($image->width)->toBe(1200)
        ->and($image->height)->toBe(800)
        ->and($image->srcset)->toContain('thumb-jpg.jpg 400w')
        ->and($image->srcset)->toContain('card-jpg.jpg 800w')
        ->and($image->srcset)->toContain('large-jpg.jpg 1200w')
        ->and($image->srcset)->not->toContain('xl-jpg')
        ->and(array_keys($image->sources))->toBe(['image/avif', 'image/webp'])
        ->and($image->src)->toEndWith('large-jpg.jpg');
});

it('falls back to the original while renditions are still queued', function () {
    config(['media-library.queue_connection_name' => 'database']);

    /** @var Media $media */
    $media = Product::factory()->create()->addMedia(photo(2400, 1600))->toMediaCollection('gallery')->refresh();
    $image = $media->responsiveImage();

    expect($media->hasGeneratedConversion('card-jpg'))->toBeFalse()
        ->and($image->src)->toBe($media->getUrl())
        ->and($image->sources)->toBe([])
        ->and($image->width)->toBe(2400);
});

it('renders a media photo with x-image', function () {
    $media = Product::factory()->create()->addMedia(photo(1200, 800))->toMediaCollection('gallery')->refresh();

    $this->blade('<x-image :image="$image" alt="Bitumen drums" sizes="50vw" />', ['image' => $media->responsiveImage()])
        ->assertSee('<source type="image/avif"', false)
        ->assertSee('width="1200"', false)
        ->assertSee('alt="Bitumen drums"', false);
});

it('picks the link preview photo: hero, then gallery, then the category hero', function () {
    $product = Product::factory()->create();
    expect($product->shareImage())->toBeNull();

    $categoryHero = $product->category->addMedia(photo(1600, 1000))->toMediaCollection('hero');
    expect($product->fresh()->shareImage()?->is($categoryHero))->toBeTrue();

    $gallery = $product->addMedia(photo(1600, 1000))->toMediaCollection('gallery');
    expect($product->fresh()->shareImage()?->is($gallery))->toBeTrue();

    $hero = $product->addMedia(photo(1600, 1000))->toMediaCollection('hero');
    expect($product->fresh()->shareImage()?->is($hero))->toBeTrue()
        ->and($hero->refresh()->hasGeneratedConversion('og'))->toBeTrue();
});

it('makes JPEG renditions progressive with the lossless jpegoptim pass', function () {
    if ((new ExecutableFinder)->find('jpegoptim') === null) {
        $this->markTestSkipped('jpegoptim is not installed.');
    }

    $media = Product::factory()->create()->addMedia(photo(1200, 800))->toMediaCollection('gallery')->refresh();

    // SOF2 marks a progressive JPEG; GD writes baseline (SOF0) on its own.
    expect(file_get_contents($media->getPath('card-jpg')))->toContain("\xFF\xC2");
});
