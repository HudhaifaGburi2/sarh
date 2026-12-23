<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Carbon;

/**
 * One sign-in code sent to a phone. Pruned a day after it expires (model:prune).
 *
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 */
#[Fillable(['phone_e164', 'channel', 'code_hash', 'attempts', 'expires_at', 'consumed_at', 'ip_hash'])]
class OtpChallenge extends Model
{
    use Prunable;

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'expires_at' => 'datetime', 'consumed_at' => 'datetime'];
    }

    /** @return Builder<OtpChallenge> */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now()->subDay());
    }
}
