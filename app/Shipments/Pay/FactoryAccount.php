<?php

namespace App\Shipments\Pay;

use App\Enums\ShipmentStatus;
use App\Models\FactoryPayment;
use App\Models\Shipment;
use App\Models\Site;

/** How we stand with a factory, in dollars: what the weighed trucks cost, and what was paid. */
final readonly class FactoryAccount
{
    /**
     * @param  numeric-string  $due
     * @param  numeric-string  $paid
     * @param  int  $open  trucks whose cost is not known: no price, or no confirmed weight
     */
    private function __construct(public string $due, public string $paid, public int $open) {}

    public static function of(Site $site): self
    {
        $trips = Shipment::query()->where('loading_site_id', $site->id)->whereNotNull('driver_id')->where('status', '!=', ShipmentStatus::Cancelled);

        return new self(
            bcadd((string) (clone $trips)->sum('factory_due'), '0', 2),
            bcadd((string) FactoryPayment::query()->whereBelongsTo($site)->counted()->sum('amount'), '0', 2),
            (clone $trips)->whereNull('factory_due')->whereNotIn('status', [ShipmentStatus::Assigned, ShipmentStatus::AtLoading])->count(),
        );
    }

    /** @return numeric-string less than zero when we paid ahead */
    public function left(): string
    {
        return bcsub($this->due, $this->paid, 2);
    }
}
