<?php

namespace App\Console\Commands;

use App\Support\Images\ResponsiveImage;
use GdImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Resizes the brand images in resources/images/source into AVIF, WebP and JPEG at
 * several widths (public/images/r, content-hashed names, safe to cache forever) and
 * records them, with a tiny blurred placeholder, in resources/images/responsive.json.
 * Catalogue photos do not go through here: the media library handles them.
 */
#[Signature('sarh:images {--source= : Folder of source images} {--output= : Public folder for the results} {--manifest= : Manifest file} {--widths=480,768,1080,1440,1920,2560}')]
#[Description('Build responsive AVIF/WebP/JPEG versions of the brand images')]
class BuildResponsiveImages extends Command
{
    private const QUALITY = ['avif' => 52, 'webp' => 76, 'jpeg' => 80];

    public function handle(): int
    {
        if (! function_exists('imageavif') || ! function_exists('imagewebp')) {
            $this->error('PHP GD needs AVIF and WebP support.');

            return self::FAILURE;
        }

        $source = $this->option('source') ?: resource_path('images/source');
        $output = $this->option('output') ?: public_path('images/r');
        $widths = array_map('intval', explode(',', (string) $this->option('widths')));
        $manifestPath = $this->option('manifest') ?: ResponsiveImage::manifestPath();
        $publicPrefix = trim(str_replace(public_path(), '', $output), '/');

        File::ensureDirectoryExists($output);
        $manifest = [];

        foreach (File::files($source) as $file) {
            if (! in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png'], true)) {
                continue;
            }

            $name = $file->getFilenameWithoutExtension();
            $image = $this->load($file->getPathname());
            [$width, $height] = [imagesx($image), imagesy($image)];

            File::delete(File::glob("{$output}/{$name}-*"));

            $entry = ['width' => $width, 'height' => $height, 'formats' => [], 'placeholder' => $this->placeholder($image)];
            $targets = array_values(array_unique(array_filter([...$widths, $width], fn (int $w): bool => $w <= $width)));
            sort($targets);

            foreach ($targets as $target) {
                $resized = $target === $width ? $image : imagescale($image, $target, (int) round($height * $target / $width), IMG_BICUBIC);
                if ($resized === false) {
                    throw new RuntimeException("Could not resize {$name} to {$target}px.");
                }

                foreach (self::QUALITY as $format => $quality) {
                    $tmp = tempnam(sys_get_temp_dir(), 'img');
                    $this->encode($resized, $format, $tmp, $quality);
                    $hash = substr(hash_file('xxh128', $tmp), 0, 10);
                    $extension = $format === 'jpeg' ? 'jpg' : $format;
                    $filename = "{$name}-{$target}.{$hash}.{$extension}";
                    File::move($tmp, "{$output}/{$filename}");
                    chmod("{$output}/{$filename}", 0644);
                    $entry['formats'][$format][] = ['width' => $target, 'path' => "{$publicPrefix}/{$filename}"];
                }
            }

            $manifest[$name] = $entry;
            $this->components->task("{$name} ({$width}×{$height}, ".count($targets).' widths)');
        }

        ksort($manifest);
        File::put($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        ResponsiveImage::flush();

        return self::SUCCESS;
    }

    private function load(string $path): GdImage
    {
        $image = imagecreatefromstring((string) file_get_contents($path));
        if ($image === false) {
            throw new RuntimeException("Could not read {$path}.");
        }
        imagepalettetotruecolor($image);

        return $image;
    }

    private function encode(GdImage $image, string $format, string $path, int $quality): void
    {
        $ok = match ($format) {
            'avif' => imageavif($image, $path, $quality, 6),
            'webp' => imagewebp($image, $path, $quality),
            default => (function () use ($image, $path, $quality): bool {
                imageinterlace($image, true);

                return imagejpeg($image, $path, $quality);
            })(),
        };

        if (! $ok) {
            throw new RuntimeException("Could not write {$format} to {$path}.");
        }
    }

    /** 24px-wide WebP as a data URI; the component blurs it while the real image loads. */
    private function placeholder(GdImage $image): string
    {
        $tiny = imagescale($image, 24, max(1, (int) round(imagesy($image) * 24 / imagesx($image))), IMG_BILINEAR_FIXED);
        if ($tiny === false) {
            throw new RuntimeException('Could not build the placeholder.');
        }
        ob_start();
        imagewebp($tiny, null, 40);

        return 'data:image/webp;base64,'.base64_encode((string) ob_get_clean());
    }
}
