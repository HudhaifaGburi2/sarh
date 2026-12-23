<?php

namespace App\Events;

use App\Models\LoadingCertificate;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Something on a certificate does not fit, or only the photo says it: a person has to look. */
final class CertificateNeedsReview implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly LoadingCertificate $certificate) {}
}
