<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShipmentPaper;
use App\Support\PrivateFile;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The photo of a paper of a trip, for staff who may see trips. */
class ShipmentPaperController extends Controller
{
    public function __invoke(ShipmentPaper $paper): StreamedResponse
    {
        Gate::authorize('view', $paper->shipment);

        $photo = $paper->photo() ?? abort(404);

        return PrivateFile::show($photo, "{$paper->shipment->tracking_no}-{$photo->file_name}");
    }
}
