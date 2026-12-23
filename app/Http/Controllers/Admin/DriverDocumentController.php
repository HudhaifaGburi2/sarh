<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DriverDocument;
use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Support\PrivateFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One photo of a driver's papers, for staff with drivers.private. Every opening is logged. */
class DriverDocumentController extends Controller
{
    public function __invoke(Request $request, Driver $driver, DriverDocument $document): StreamedResponse
    {
        Gate::authorize('viewPrivate', $driver);

        $media = $driver->document($document) ?? abort(404);

        activity('drivers')->performedOn($driver)->causedBy($request->user())
            ->event('viewed_document')->withProperties(['document' => $document->value])->log('viewed_document');

        return PrivateFile::show($media);
    }
}
