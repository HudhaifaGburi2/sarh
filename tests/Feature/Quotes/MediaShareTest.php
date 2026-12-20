<?php

use App\Models\Media;
use App\Support\Images\ImageSanitizer;
use App\Support\ShareLinks;

it('round-trips media ids through signed short hashes', function () {
    foreach ([1, 61, 62, 3843, 987654321] as $id) {
        expect(ShareLinks::decode(ShareLinks::encode($id)))->toBe($id);
    }

    $hash = ShareLinks::encode(42);
    $tampered = ShareLinks::encode(43);

    expect(ShareLinks::decode(substr($tampered, 0, -4).substr($hash, -4)))->toBeNull()
        ->and(ShareLinks::decode('abc'))->toBeNull()
        ->and(ShareLinks::decode('ab-cd!'))->toBeNull();
});

it('sends people to the large photo and gives link-preview bots Open Graph tags', function () {
    $grade = demoCatalogue(photos: true);
    $photo = $grade->photos()->first();
    $url = ShareLinks::forMedia($photo, 'en');

    $this->get($url)->assertRedirect($photo->lightboxImage()['src']);

    $this->get($url, ['User-Agent' => 'WhatsApp/2.24.1 A'])
        ->assertOk()
        ->assertSee('<meta property="og:title" content="Bitumen 60/70 | Sarh Al-Ofuq">', false)
        ->assertSee('property="og:image"', false)
        ->assertSee('<link rel="canonical" href="'.$grade->publicUrl('en').'">', false)
        ->assertSee('Penetration at 25', false);
})->skip(fn () => ! ImageSanitizer::available(), 'Needs ImageMagick for the placeholder photos.');

it('hides photos of unpublished grades and refuses unknown hashes', function () {
    $grade = demoCatalogue(photos: true);
    $photo = $grade->photos()->first();
    $grade->update(['is_published' => false]);

    $this->get(ShareLinks::forMedia($photo))->assertNotFound();
    $this->get('/m/'.ShareLinks::encode(999999))->assertNotFound();
    $this->get('/m/zzzzzzzz')->assertNotFound();
})->skip(fn () => ! ImageSanitizer::available(), 'Needs ImageMagick for the placeholder photos.');

it('never shares documents', function () {
    $file = tempnam(sys_get_temp_dir(), 'sheet').'.pdf';
    file_put_contents($file, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    $pdf = demoCatalogue()->addMedia($file)->toMediaCollection('spec_sheet');

    expect($pdf)->toBeInstanceOf(Media::class);
    $this->get(ShareLinks::forMedia($pdf))->assertNotFound();
});
