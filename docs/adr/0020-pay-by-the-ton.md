# ADR 0020: pay by the ton, for the driver and the factory

- Status: proposed; it follows the manager's answers of 24 December 2026, which the owner still has to confirm
- Date: 24 December 2026
- Context: the factory and the driver are both paid on the net weight of القبان (ADR 0019), in US dollars. For
  jumbo bags and barrels the weight of the iron and packing is taken off for the factory, never for the driver.

## The driver

- A load or a trip has a price for one ton (`driver_rate`) or one amount for the trip. By the ton is the
  default; one amount stays possible, because some trips are agreed that way.
- `driver_fee` stays the amount of the trip everywhere. By the ton it is an estimate from the planned weight
  until our staff confirm the slip, and then the price times the net weight, rounded to cents.
  A price in dinars stays possible, as before.
- The driver sees "30 USD per ton (about 1,020 USD)", and after the weighing the exact amount. The first
  weighing is no news; a later correction is.
- An advance may be paid before the weighing. When less was loaded than planned it can be more than the pay:
  the office sees by how much, and no money is asked back by itself.
- A trip by the ton closes only once its weight is confirmed, because a closed trip takes no slip any more.
  Such a trip takes a slip from any place, not only from a factory.
- A trader who brings the trucks pays their drivers (ADR 0030): such loads and trips have neither a price for a ton nor
  an amount. We still owe the factory for what they load.

## The factory

- A load or a trip has the factory's price for one ton (`factory_rate`), and a trip what is taken off
  (`factory_less_kg`). What we owe is known once the weight is confirmed.
- Factories are paid for several trucks at once, or ahead, so a payment belongs to the factory
  (`factory_payments`), not to a truck. Admin › Transport › Factory accounts shows owed, paid and left.
- Only dollars. A payment is voided with a reason, never edited or deleted.
- Drivers, customers and manufacturers never see the factory's price: it is not in the trip's history, but in
  the staff's activity log.
