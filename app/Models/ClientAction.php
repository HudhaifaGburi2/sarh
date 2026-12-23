<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** The keys of actions already done (App\Support\Once). Kept a month: no phone is offline longer. */
class ClientAction extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    /** @return Builder<ClientAction> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(30));
    }
}
