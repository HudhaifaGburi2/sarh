<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShipmentPaper;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The photo of a paper of a trip, for staff who may see trips. */
class ShipmentPaperController extends Controller
{
    public function __invoke(ShipmentPaper $paper): StreamedResponse
    {
        Gate::authorize('view', $paper->shipment);

        $photo = $paper->photo() ?? abort(404);

        return Storage::disk($photo->disk)->response($photo->getPathRelativeToRoot(), "{$paper->shipment->tracking_no}-{$photo->file_name}", [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
