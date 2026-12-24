<?php

namespace App\Customs;

use App\Enums\ClearanceStatus;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Events\ClearanceMoved;
use App\Models\CustomsClearance;
use App\Models\Shipment;
use App\Shipments\Journal;
use App\Support\Digits;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;
use Illuminate\Support\Str;

/**
 * The steps of a customs file, by our staff or by the broker. ClearanceStatus::next() says what
 * may follow what. A step it already took changes nothing.
 */
final class MoveClearance
{
    /** Declared to customs, for the first time or again. @throws Refused */
    public function submit(CustomsClearance $clearance, Origin $by, string $declarationNo): CustomsClearance
    {
        return $this->move($clearance, ClearanceStatus::Submitted, $by, $declarationNo, ['declaration_no' => Digits::latin(trim($declarationNo)), 'remark' => null, 'cleared_at' => null]);
    }

    /** Customs ask for something. @throws Refused */
    public function ask(CustomsClearance $clearance, Origin $by, string $question): CustomsClearance
    {
        return $this->move($clearance, ClearanceStatus::Query, $by, $question, ['remark' => $question]);
    }

    /**
     * The truck may go.
     *
     * @param  string|null  $feeUsd  what it cost, as a decimal string; null when the bill comes later
     *
     * @throws Refused
     */
    public function clear(CustomsClearance $clearance, Origin $by, ?string $declarationNo = null, ?string $feeUsd = null): CustomsClearance
    {
        return $this->move($clearance, ClearanceStatus::Cleared, $by, null, [
            'remark' => null, 'cleared_at' => $by->at, ...filled($declarationNo) ? ['declaration_no' => Digits::latin(trim($declarationNo))] : [], ...$feeUsd !== null ? ['fee_usd' => $feeUsd] : [],
        ]);
    }

    /** @throws Refused */
    public function reject(CustomsClearance $clearance, Origin $by, string $reason): CustomsClearance
    {
        return $this->move($clearance, ClearanceStatus::Rejected, $by, $reason, ['remark' => $reason]);
    }

    /** The trip was called off, or the file is for a border the truck does not use. @throws Refused */
    public function cancel(CustomsClearance $clearance, Origin $by): CustomsClearance
    {
        return $this->move($clearance, ClearanceStatus::Cancelled, $by, null, []);
    }

    /** The truck uses this border after all: a cancelled file begins again. @throws Refused */
    public function reopen(CustomsClearance $clearance, Origin $by): CustomsClearance
    {
        return $this->move($clearance, ClearanceStatus::Collecting, $by, null, ['declaration_no' => null, 'remark' => null, 'submitted_at' => null]);
    }

    /** @param array<string, mixed> $change */
    private function move(CustomsClearance $clearance, ClearanceStatus $to, Origin $by, ?string $note, array $change): CustomsClearance
    {
        return Once::run($by, "customs.{$to->value}", function () use ($clearance, $to, $by, $note, $change): CustomsClearance {
            // Always the shipment first, then its customs file.
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($clearance->shipment_id);
            $clearance = CustomsClearance::query()->lockForUpdate()->findOrFail($clearance->id);
            $from = $clearance->status;

            if ($from === $to) {
                // Someone else declared it meanwhile with another number: say so instead of losing this one.
                if ($to === ClearanceStatus::Submitted && ($change['declaration_no'] ?? null) !== $clearance->declaration_no) {
                    throw new Refused(Refusal::WrongStep, ['status' => $from->getLabel()]);
                }

                return $clearance;
            }
            // Only our staff take back what was done by mistake.
            if (! in_array($to, $from->next(), true) || ($from === ClearanceStatus::Cleared && ! $by->isStaff())) {
                throw new Refused($from === ClearanceStatus::Cleared ? Refusal::CustomsDone : Refusal::WrongStep, ['status' => $from->getLabel()]);
            }

            // An answer to customs, or "not cleared yet", is still the same declaration: the wait goes on from its first day.
            $isNew = $to === ClearanceStatus::Submitted && ($clearance->submitted_at === null || in_array($from, [ClearanceStatus::Collecting, ClearanceStatus::Rejected], true));
            $clearance->fill(['status' => $to, ...$change, ...$isNew ? ['submitted_at' => $by->at] : []]);

            if (! in_array($to, [ClearanceStatus::Cancelled, ClearanceStatus::Collecting], true) && blank($clearance->declaration_no)) {
                throw new Refused(Refusal::NeedsDeclaration);
            }

            $clearance->save();
            Journal::write($shipment, ShipmentEventType::Customs, $by, [
                'note' => Str::limit(implode(' · ', array_filter([$to->label('ar'), $note])), 490), 'site_id' => $clearance->border_site_id,
            ]);
            ClearanceMoved::dispatch($clearance, $from, $by->isStaff());

            return $clearance;
        });
    }
}
