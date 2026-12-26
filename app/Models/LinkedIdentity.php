<?php

namespace App\Models;

use App\Sso\Provider;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An account elsewhere, such as Google, that opens an account here (ADR 0031).
 *
 * @property Provider $provider
 */
#[Fillable(['user_id', 'provider', 'subject', 'email'])]
class LinkedIdentity extends Model
{
    protected function casts(): array
    {
        return ['provider' => Provider::class];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
