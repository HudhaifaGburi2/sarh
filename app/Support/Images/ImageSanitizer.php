<?php

namespace App\Support\Images;

use Imagick;
use RuntimeException;

/**
 * Prepares an uploaded photo before any rendition is made:
 * - applies the EXIF orientation to the pixels,
 * - removes all metadata (EXIF, GPS location, XMP, IPTC) but keeps the colour profile,
 * - converts HEIC and other formats to JPEG, and CMYK to sRGB,
 * - scales the long edge down to ImageRenditions::MAX_EDGE,
 * - makes a 24px WebP placeholder for blur-up loading.
 *
 * The file is rewritten in place (or next to it, when the extension changes).
 */
final class ImageSanitizer
{
    /** @var array<string, array{0: string, 1: string}> Imagick format => [extension, MIME type] */
    private const KEEP = ['JPEG' => ['jpg', 'image/jpeg'], 'PNG' => ['png', 'image/png'], 'WEBP' => ['webp', 'image/webp']];

    public static function available(): bool
    {
        return extension_loaded('imagick');
    }

    public function sanitize(string $path): SanitizedImage
    {
        if (! self::available()) {
            throw new RuntimeException('The imagick PHP extension is required to prepare uploaded photos.');
        }

        $image = new Imagick;
        $image->readImage($path.'[0]');

        $this->orient($image);

        if ($image->getImageColorspace() === Imagick::COLORSPACE_CMYK) {
            $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
        }

        $profiles = $image->getImageProfiles('icc', true);
        $image->stripImage();
        if (isset($profiles['icc'])) {
            $image->profileImage('icc', $profiles['icc']);
        }

        if (max($image->getImageWidth(), $image->getImageHeight()) > ImageRenditions::MAX_EDGE) {
            $image->resizeImage(ImageRenditions::MAX_EDGE, ImageRenditions::MAX_EDGE, Imagick::FILTER_LANCZOS, 1, true);
        }

        [$extension, $mime] = self::KEEP[strtoupper($image->getImageFormat())] ?? self::KEEP['JPEG'];
        $image->setImageFormat($extension === 'jpg' ? 'jpeg' : $extension);

        if ($extension === 'jpg') {
            $image->setImageCompressionQuality(92);
            $image->setInterlaceScheme(Imagick::INTERLACE_PLANE);
        }

        $target = preg_replace('/\.[^.\/]+$/', '', $path).'.'.$extension;
        $image->writeImage($target);

        if ($target !== $path && is_file($path)) {
            unlink($path);
        }

        $placeholder = $this->placeholder($image);
        $result = new SanitizedImage($target, $mime, $image->getImageWidth(), $image->getImageHeight(), $placeholder);
        $image->clear();

        return $result;
    }

    private function orient(Imagick $image): void
    {
        match ($image->getImageOrientation()) {
            Imagick::ORIENTATION_TOPRIGHT => $image->flopImage(),
            Imagick::ORIENTATION_BOTTOMRIGHT => $image->rotateImage('black', 180),
            Imagick::ORIENTATION_BOTTOMLEFT => $image->flipImage(),
            Imagick::ORIENTATION_LEFTTOP => $image->transposeImage(),
            Imagick::ORIENTATION_RIGHTTOP => $image->rotateImage('black', 90),
            Imagick::ORIENTATION_RIGHTBOTTOM => $image->transverseImage(),
            Imagick::ORIENTATION_LEFTBOTTOM => $image->rotateImage('black', -90),
            default => null,
        };

        $image->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
    }

    private function placeholder(Imagick $image): string
    {
        $tiny = clone $image;
        $tiny->thumbnailImage(24, 0);
        $tiny->setImageFormat('webp');
        $tiny->setImageCompressionQuality(40);
        $data = $tiny->getImageBlob();
        $tiny->clear();

        return 'data:image/webp;base64,'.base64_encode($data);
    }
}
