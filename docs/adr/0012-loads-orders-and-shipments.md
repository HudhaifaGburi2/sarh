# ADR 0012: Loads, orders and shipments

- Status: accepted by the owner in outline; the points marked *open* are not confirmed
- Date: 23 December 2026
- Context: the owner announces a product, a quantity and a number of trucks. Drivers who are free
  accept, the count goes down until it is full, and staff decide how long a full announcement
  stays visible. One بوجر is one truck, so one shipment is one truck. This step covers the
  announcement to the arrival. The بوجر, delivery papers, pay and live tracking follow.

## 1. Four tables, one line

`orders` (what a customer bought) → `loads` (one announcement) → `load_places` (one driver's place
on it) → `shipments` (one truck's trip), with `shipment_events` as its history.

- A load may have no order (our own goods) and a shipment may have no load (planned by hand).
- **A load's number is its id, from 101**: drivers say "نقلة 125" on the phone and to the bot.
- A shipment has a tracking number that cannot be guessed (`SH-261223-K7QM`).
- A shipment copies the driver, plate, weight and pay when it starts. Changing the driver's truck
  later does not change an old trip.
- Weights are whole kilograms. Staff type and read tons.

## 2. Actions, called by every door

`App\Loads` and `App\Shipments` hold one class for each thing that can happen (accept, wait, leave,
publish, move a trip). The driver app, the admin, the WhatsApp bot and later the companies' pages
call the same classes with an `Origin`: who, through which door, when. No rule is in a controller
or a page.

- **A "no" is a `Refused` with a reason code** (`App\Enums\Refusal`). The API answers 409 with the
  code and a sentence, the admin shows the sentence, the bot can offer the way out.
- **Events are sent after the commit** (`LoadOpened`, `PlaceOffered`, `ShipmentMoved` …), so a
  message never announces something that was rolled back.

## 3. The last place goes to one driver

- Every change locks the load's row first, then the place, then the shipment, always in that
  order. Thirty drivers pressing in the same second are served one after another (tested with
  separate processes on MariaDB).
- The database refuses what the code should never do: more taken than needed, two live places of a
  driver on a load, two live trips of a driver or of a truck.
- **One press is one action.** The app sends an `Idempotency-Key`, the bot WhatsApp's message id.
  `client_actions` remembers it for 30 days, so a press repeated on a weak network does nothing
  new.

## 4. The waiting list

- When a load is full, a driver may wait. A place that comes free is **offered** to the first in the
  list who can take it now, for 30 minutes, then to the next. An offer made after 22:00 runs from
  07:00. *Open: 30 minutes.*
- A waiting driver who is on another trip keeps their turn. They are passed over until they are
  free, and asked within a minute if a place is still open then.
- A driver who let an offer pass is told so, and may wait again behind the others.
- A cancellation less than 24 hours before loading, and not coming, are counted on the driver's
  page. Staff can excuse one. Nothing is done with the count yet. *Open: 24 hours.*
- A full load stays visible for 48 hours; each load can have its own number. *Open: 48 hours.*

The numbers are in Admin › Settings › Loads and trips.

## 5. What a driver sees

- Loads of their products to their countries, or loads for chosen drivers only.
- The town and country of both ends, never the customer or the names of the sites. Those, with the
  phone numbers and the map, come with the trip.
- The pay, once signed in and approved. It is not in the text staff paste in the WhatsApp group.
  *Open.*
- One trip at a time. Papers must be valid until the end of loading; the passport only when the
  trip leaves Iraq.

Staff can add a driver whom the audience, products or availability would leave out. Papers,
approval, the truck and one trip at a time hold for them too.

## 6. A trip moves forward only

- The driver reports arriving at loading, the border, crossing it, and arriving. Staff can set any
  later step. A step that nobody reported is shown as not reported, not invented.
- "Loaded" will come from a confirmed بوجر and "delivered" from the receipt. Until those steps are
  built, staff set them.
- The driver may cancel until the truck is loaded; after that only staff.
- The time of a step is when it happened, as the phone says, and never before the previous step.
- The trip is kept on the phone, so its addresses and numbers open without internet. Signing out
  erases it.

## 7. Merchants

Staff may enter a company before its owner signs in. When a phone confirmed by code is that
company's contact phone, the account is attached to it. A quotation request that staff link to
another company never opens that company to whoever sent the request.
