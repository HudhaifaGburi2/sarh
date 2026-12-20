<?php

namespace Tests\Support;

/**
 * Writes a JPEG with an EXIF block holding an orientation and a GPS latitude, as a
 * phone camera would. GD cannot write EXIF, so the APP1 segment is built by hand
 * (little-endian TIFF: IFD0 with Orientation and a GPS IFD pointer, then the GPS IFD).
 */
final class ExifJpeg
{
    public static function make(string $path, int $width, int $height, int $orientation = 1): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, (int) imagecolorallocate($image, 200, 60, 40));
        ob_start();
        imagejpeg($image, null, 90);
        $jpeg = (string) ob_get_clean();

        $tiff = 'II'.pack('v', 42).pack('V', 8)
            // IFD0: 2 entries, then the next-IFD offset (none).
            .pack('v', 2)
            .pack('vvV', 0x0112, 3, 1).pack('vv', $orientation, 0)
            .pack('vvVV', 0x8825, 4, 1, 38)
            .pack('V', 0)
            // GPS IFD at offset 38: latitude reference and latitude (3 rationals at offset 68).
            .pack('v', 2)
            .pack('vvV', 0x0001, 2, 2)."N\0\0\0"
            .pack('vvVV', 0x0002, 5, 3, 68)
            .pack('V', 0)
            .pack('VVVVVV', 33, 1, 18, 1, 0, 1);

        $app1 = "Exif\0\0".$tiff;
        $segment = "\xFF\xE1".pack('n', strlen($app1) + 2).$app1;

        file_put_contents($path, substr($jpeg, 0, 2).$segment.substr($jpeg, 2));

        return $path;
    }
}
