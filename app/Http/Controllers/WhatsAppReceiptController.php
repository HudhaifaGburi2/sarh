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
    public function __invoke(ShipmentPaper $paper): Response
    {
        // Never البوجر: it names our supplier.
        abort_unless($paper->kind === ShipmentPaperKind::Receipt, 404);
        $photo = $paper->photo() ?? abort(404);

        $headers = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex'];

        // WhatsApp shows JPEG and PNG, and refuses the WebP that some phones send us.
        if ($photo->mime_type === 'image/webp') {
            $image = new Imagick;
            $image->readImageBlob((string) Storage::disk($photo->disk)->get($photo->getPathRelativeToRoot()));
            $image->setImageFormat('jpeg');

            return response($image->getImageBlob(), 200, [...$headers, 'Content-Type' => 'image/jpeg']);
        }

        return Storage::disk($photo->disk)->response($photo->getPathRelativeToRoot(), headers: $headers);
    }
}
