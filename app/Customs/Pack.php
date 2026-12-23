<?php

namespace App\Customs;

use App\Enums\CustomsPaperKind;
use App\Enums\DriverDocument;
use App\Enums\ShipmentPaperKind;
use App\Models\CustomsClearance;
use App\Models\CustomsPaper;
use App\Models\Driver;
use App\Settings\CustomsSettings;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * All papers of one truck for customs in one place: those of its order, its own, the بوجر of the
 * trip and the driver's. Nothing is copied, so a photo the driver renews is the new one here too.
 */
final class Pack
{
    /** What to load for it. */
    public const RELATIONS = ['shipment.loadingSite', 'shipment.order.customsPapers.media', 'shipment.certificate', 'shipment.papers.media', 'shipment.driver.media', 'papers.media'];

    /** @var Collection<int, PackItem> */
    public readonly Collection $items;

    /** @param bool $withDriver a broker sees the driver's own papers only while there is something to do */
    public function __construct(public readonly CustomsClearance $clearance, bool $withDriver = true)
    {
        $wanted = self::wanted();
        $given = $this->given();
        $kinds = collect(CustomsPaperKind::cases())->filter(fn (CustomsPaperKind $kind): bool => in_array($kind, $wanted, true) || $given->has($kind->value) || $kind === CustomsPaperKind::Certificate);

        $this->items = $kinds->reject(fn (CustomsPaperKind $kind): bool => $kind->isDrivers() && ! $withDriver)
            ->flatMap(fn (CustomsPaperKind $kind): array => $this->of($kind, in_array($kind, $wanted, true), $given))->values();
    }

    /** For the company that clears it. */
    public static function forBroker(CustomsClearance $clearance): self
    {
        return new self($clearance, $clearance->status->isOpen());
    }

    /** @return list<CustomsPaperKind> */
    public static function wanted(): array
    {
        return array_values(array_filter(array_map(CustomsPaperKind::tryFrom(...), app(CustomsSettings::class)->papers)));
    }

    /** @return Collection<int, PackItem> */
    public function missing(): Collection
    {
        return $this->items->filter->isMissing()->values();
    }

    /** "7 / 9" of those we want. */
    public function count(): string
    {
        $wanted = $this->items->where('isWanted', true)->groupBy(fn (PackItem $item): string => $item->kind->value);

        return $wanted->filter(fn (Collection $same): bool => $same->contains->isThere())->count().' / '.$wanted->count();
    }

    public function find(string $key): ?PackItem
    {
        return $this->items->first(fn (PackItem $item): bool => $item->key() === $key);
    }

    /** @return Collection<string, Collection<int, CustomsPaper>> by kind; the truck's own go before the order's */
    private function given(): Collection
    {
        return $this->clearance->papers->toBase()->concat($this->clearance->shipment->order->customsPapers ?? [])->groupBy(fn (CustomsPaper $paper): string => $paper->kind->value);
    }

    /**
     * @param  Collection<string, Collection<int, CustomsPaper>>  $given
     * @return list<PackItem>
     */
    private function of(CustomsPaperKind $kind, bool $isWanted, Collection $given): array
    {
        $trip = $this->clearance->shipment;

        if ($kind === CustomsPaperKind::Certificate) {
            $certificate = $trip->certificate?->isConfirmed() ? $trip->certificate : null;
            $photo = $certificate ? $trip->paper(ShipmentPaperKind::Certificate)?->photo() : null;

            return $trip->needsCertificate() || $certificate ? [new PackItem($kind, $isWanted, array_filter([$photo]), 'trip', $certificate?->certificate_no, isKnown: $certificate !== null)] : [];
        }
        if ($kind->isDrivers()) {
            return [new PackItem($kind, $isWanted, $this->driverFiles($trip->driver, $kind), 'driver')];
        }

        $papers = $given->get($kind->value);

        return $papers ? array_values($papers->map(fn (CustomsPaper $paper): PackItem => new PackItem($kind, $isWanted, array_filter([$paper->file()]), $paper->order_id ? 'order' : 'truck', $paper->number, $paper))->all())
            : [new PackItem($kind, $isWanted, [], 'truck')];
    }

    /** @return list<Media> */
    private function driverFiles(?Driver $driver, CustomsPaperKind $kind): array
    {
        return array_values(array_filter(array_map(fn (DriverDocument $document): ?Media => $driver?->document($document), $kind->driverDocuments())));
    }
}
