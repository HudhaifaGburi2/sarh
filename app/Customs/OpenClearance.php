<?php

namespace App\Customs;

use App\Enums\ClearanceStatus;
use App\Enums\CustomsDirection;
use App\Enums\OrganizationType;
use App\Enums\Refusal;
use App\Enums\ShipmentEventType;
use App\Enums\ShipmentStatus;
use App\Events\ClearanceMoved;
use App\Models\CustomsClearance;
use App\Models\Organization;
use App\Models\Shipment;
use App\Models\Site;
use App\Settings\CustomsSettings;
use App\Shipments\Journal;
use App\Support\Once;
use App\Support\Origin;
use App\Support\Refused;

/** Opens a truck's customs file at a border. The same one again gives back the file there is; a cancelled one begins again. */
final class OpenClearance
{
    public function __construct(private readonly CustomsSettings $settings, private readonly MoveClearance $move) {}

    /** @throws Refused for a trip inside the country, or one that is over */
    public function __invoke(Shipment $shipment, Site $border, Origin $by, CustomsDirection $direction = CustomsDirection::Export): CustomsClearance
    {
        return Once::run($by, 'customs.open', function () use ($shipment, $border, $by, $direction): CustomsClearance {
            $shipment = Shipment::query()->with(['loadingSite', 'destination'])->lockForUpdate()->findOrFail($shipment->id);

            $there = $shipment->clearances()->where('border_site_id', $border->id)->where('direction', $direction)->first();

            if ($there && $there->status !== ClearanceStatus::Cancelled) {
                return $there;
            }
            if (! $shipment->crossesBorder()) {
                throw new Refused(Refusal::NoBorder);
            }
            if (in_array($shipment->status, [ShipmentStatus::Cancelled, ShipmentStatus::Closed], true)) {
                throw new Refused(Refusal::WrongStep, ['status' => $shipment->status->getLabel()]);
            }

            if ($there) {
                return $this->move->reopen($there, $by->step());
            }

            $clearance = CustomsClearance::query()->create([
                'shipment_id' => $shipment->id, 'border_site_id' => $border->id, 'direction' => $direction,
                'broker_id' => $this->broker()?->id, 'usual_usd' => $this->settings->usual_usd,
            ]);
            $shipment->update(['border_site_id' => $shipment->border_site_id ?? $border->id]);
            Journal::write($shipment, ShipmentEventType::Customs, $by, ['note' => $border->name, 'site_id' => $border->id]);
            ClearanceMoved::dispatch($clearance, null, $by->isStaff());

            return $clearance;
        });
    }

    /** The one in the settings, as long as we still work with it. */
    private function broker(): ?Organization
    {
        return Organization::query()->approved(OrganizationType::Broker)->find($this->settings->broker_id);
    }
}
