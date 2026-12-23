<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A seal of a confirmed certificate. */
#[Fillable(['loading_certificate_id', 'issuer', 'seal_no'])]
class CertificateSeal extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<LoadingCertificate, $this> */
    public function certificate(): BelongsTo
    {
        return $this->belongsTo(LoadingCertificate::class, 'loading_certificate_id');
    }
}
