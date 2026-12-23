<?php

namespace App\Http\Controllers;

use App\Enums\ShipmentPaperKind;
use App\Models\ShipmentPaper;
use Illuminate\Support\Facades\Storage;
use Imagick;
use Symfony\Component\HttpFoundation\Response;

/** The photo of a delivery receipt for Meta, which sends it to the merchant (App\WhatsApp\ReceiptLink). */
class WhatsAppReceiptController extends Controller
{
    private const EDGE = 2000;

    public function __invoke(ShipmentPaper $paper): Response
    {
        // Never البوجر: it names our supplier.
        abort_unless($paper->kind === ShipmentPaperKind::Receipt, 404);
        $photo = $paper->photo() ?? abort(404);

        // WhatsApp takes JPEG and PNG up to 5 MB, and phones send WebP and larger ones. This is easy to read at any size.
        $image = new Imagick;
        $image->readImageBlob((string) Storage::disk($photo->disk)->get($photo->getPathRelativeToRoot()));
        $image->setImageBackgroundColor('white');
        $image = $image->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);

        if (max($image->getImageWidth(), $image->getImageHeight()) > self::EDGE) {
            $image->resizeImage(self::EDGE, self::EDGE, Imagick::FILTER_LANCZOS, 1, true);
        }

        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality(82);

        return response($image->getImageBlob(), 200, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex', 'Content-Type' => 'image/jpeg']);
    }
}
