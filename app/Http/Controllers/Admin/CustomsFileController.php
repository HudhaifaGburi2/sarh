<?php

namespace App\Http\Controllers\Admin;

use App\Customs\Declaration;
use App\Customs\Pack;
use App\Customs\PackFile;
use App\Http\Controllers\Controller;
use App\Models\CustomsClearance;
use App\Models\CustomsPaper;
use App\Support\PrivateFile;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The papers of a customs file, for staff who may see trips. The driver's own only for those who may see drivers' papers. */
class CustomsFileController extends Controller
{
    public function paper(CustomsPaper $paper): StreamedResponse
    {
        Gate::authorize('viewAny', CustomsClearance::class);

        return PrivateFile::show($paper->file() ?? abort(404));
    }

    public function pack(CustomsClearance $clearance): BinaryFileResponse
    {
        Gate::authorize('view', $clearance);
        $clearance->load([...Declaration::RELATIONS, ...Pack::RELATIONS]);
        $withDriver = $clearance->shipment->driver !== null && Gate::allows('viewPrivate', $clearance->shipment->driver);

        activity('customs')->performedOn($clearance)->causedBy(auth()->user())->event('downloaded')->withProperties(['driver_papers' => $withDriver])->log('downloaded');

        return PackFile::download($clearance, new Pack($clearance, $withDriver), app()->getLocale(), $withDriver);
    }
}
