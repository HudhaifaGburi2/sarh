<?php

namespace App\Support;

use App\Enums\Refusal;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Runs an action in one transaction, and only once for each key. The second of two copies
 * waits until the first has finished, then gets the same record back.
 */
final class Once
{
    /**
     * @template T of Model
     *
     * @param  Closure(): T  $do
     * @return T
     */
    public static function run(Origin $by, string $action, Closure $do): Model
    {
        return DB::transaction(function () use ($by, $action, $do): Model {
            if ($by->key === null) {
                return $do();
            }

            $isNew = DB::table('client_actions')->insertOrIgnore([
                'key' => $by->key, 'user_id' => $by->user?->id, 'action' => $action, 'created_at' => now(),
            ]) === 1;

            if (! $isNew) {
                // The insert waited for the first copy and holds a shared lock now. Asking for more
                // here would make several copies wait for each other.
                $seen = DB::table('client_actions')->where('key', $by->key)->sharedLock()->first();

                if (! $seen || $seen->action !== $action || $seen->subject_type === null || (int) $seen->user_id !== (int) $by->user?->id) {
                    throw new Refused(Refusal::KeyUsed);
                }

                /** @var T */
                return $seen->subject_type::query()->findOrFail($seen->subject_id);
            }

            $record = $do();
            DB::table('client_actions')->where('key', $by->key)->update(['subject_type' => $record::class, 'subject_id' => $record->getKey()]);

            return $record;
        }, attempts: 3);
    }
}
