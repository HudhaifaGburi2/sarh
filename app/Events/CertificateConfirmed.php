<?php

namespace App\Events;

use App\Models\LoadingCertificate;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A certificate counts: its trip is loaded, with this weight and these seals. */
final class CertificateConfirmed implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly LoadingCertificate $certificate) {}
}
