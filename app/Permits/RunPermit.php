<?php

namespace App\Permits;

use App\Enums\PermitStatus;
use App\Enums\Refusal;
use App\Models\Load;
use App\Models\PermitList;
use App\Models\PermitName;
use App\Models\User;
use App\Support\Refused;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The way of a برقية: draft › with the factory › approved until a day › ended. By our staff, or approved by the factory on its page. */
final class RunPermit
{
    /** @throws Refused */
    public function send(PermitList $list): PermitList
    {
        return $this->change($list, [PermitStatus::Draft], function (PermitList $list): void {
            if (! $list->names()->exists()) {
                throw new Refused(Refusal::PermitEmpty);
            }

            $list->update(['status' => PermitStatus::Sent, 'sent_at' => now()]);
        });
    }

    /** Back to a draft, to correct names before the factory has the permit. */
    public function takeBack(PermitList $list): PermitList
    {
        return $this->change($list, [PermitStatus::Sent], fn (PermitList $list) => $list->update(['status' => PermitStatus::Draft, 'sent_at' => null]));
    }

    /** The permit was given, or its last day was corrected. Its drivers may load from now on. */
    public function approve(PermitList $list, ?string $endsOn = null): PermitList
    {
        $list = $this->change($list, [PermitStatus::Sent, PermitStatus::Approved], fn (PermitList $list) => $list->update([
            'status' => PermitStatus::Approved, 'approved_at' => $list->approved_at ?? now(), 'ends_on' => $endsOn ?? self::usualEnd(),
        ]));
        RegisterDrivers::dispatch($list->id);

        return $list;
    }

    public function end(PermitList $list): PermitList
    {
        return $this->change($list, [PermitStatus::Sent, PermitStatus::Approved], fn (PermitList $list) => $list->update(['status' => PermitStatus::Ended, 'ends_on' => Carbon::parse(Load::today())->min($list->ends_on ?? Load::today())]));
    }

    /** The next برقية with the same names, for when this one's month is over. */
    public function renew(PermitList $list, User $by): PermitList
    {
        return DB::transaction(function () use ($list, $by): PermitList {
            $next = PermitList::query()->create([...$list->only(['merchant_id', 'loading_site_id', 'axis']), 'created_by' => $by->id]);
            $list->names()->whereNull('refused_at')->orderBy('id')->each(fn (PermitName $name) => $next->names()->create($name->only(['full_name', 'plate', 'details'])));

            return $next;
        });
    }

    /** The factory got the permit for the others, not for this one. */
    public function refuseName(PermitName $name, bool $refused = true): void
    {
        $name->update(['refused_at' => $refused ? now() : null]);
        activity('permits')->performedOn($name->list)->event($refused ? 'name_refused' : 'name_allowed')->withProperties(['name' => $name->id])->log($refused ? 'name_refused' : 'name_allowed');
    }

    /** A برقية lasts a month, says the owner; staff can write another day. */
    public static function usualEnd(): string
    {
        return Carbon::parse(Load::today())->addMonthNoOverflow()->toDateString();
    }

    /**
     * @param  list<PermitStatus>  $from
     * @param  Closure(PermitList): mixed  $do
     */
    private function change(PermitList $list, array $from, Closure $do): PermitList
    {
        return DB::transaction(function () use ($list, $from, $do): PermitList {
            $list = PermitList::query()->lockForUpdate()->findOrFail($list->id);

            if (! in_array($list->status, $from, true)) {
                throw new Refused(Refusal::PermitState, ['status' => $list->status->getLabel()]);
            }

            $do($list);

            return $list;
        });
    }
}
