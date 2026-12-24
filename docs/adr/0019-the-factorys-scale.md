# ADR 0019: القبان, the slip of the factory's scale

- Status: accepted; the points marked *open* are not confirmed by the owner
- Date: 24 December 2026
- Context: a driver leaves the factory with two papers. The بوجر (on real loads a government manifest,
  منافيست) lets the truck go. القبان, the slip of the weighbridge, says how much was really loaded. The
  factory and the driver are paid on its net weight.

## Decisions

- **Its own paper.** `ShipmentPaperKind::WeighSlip` is sent with `SendPaper`, like the others, and one row
  in `weigh_slips` belongs to a shipment. It is not a second certificate: it has no rules on numbers and
  seals, and the بوجر often comes from another hand at another time.
- **The trip never waits for it.** The driver may send it from the loading until staff have confirmed the
  weight. It moves no step, and sending it does not stop a driver from giving the trip back (*open*).
- **A person confirms every weight.** What was read from the photo only waits, also when all of it fits.
  Money depends on this number. Staff see the slip beside its photo, with what does not fit: another
  weight than the بوجر, another driver or truck, far from the plan, the same slip on another trip.
- **Total less empty is the net weight**, or it is refused. A slip with the net weight alone is accepted.
- **What was loaded** is `Shipment::loadedKg()`: the confirmed slip, else the confirmed بوجر, else unknown.
  The shortage, the merchant's page and the driver's history all use it.
- **It can be put right until the trip is closed.** Both weights stay in the history. A photo that comes
  later changes nothing that a person confirmed.
- `ShipmentPaperRead` is not dispatched for a slip: who listens to it speaks about the certificate.
- The number of the بوجر on a manifest is the serial number printed at the foot of the form, not the
  serial of the border post.

## Not decided here

Pay by the ton for the driver and the factory, and taking the weight of iron and packing off for the
factory (jumbo bags, barrels).
