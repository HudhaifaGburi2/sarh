# ADR 0017: a loyalty program for drivers

- Status: accepted by the owner in outline; the points marked *open* are not confirmed
- Date: 23 December 2026
- Context: good drivers are hard to find and easy to lose to the next trader. Paying more per trip is copied in a
  day. Work that comes first, a known reward and respect are not.

## 1. Points are lines, and only the closed trip earns them

- `loyalty_entries` is only added to. The balance is the sum of the lines and is stored nowhere else. A mistake is put
  right with a new line that has a reason, which the driver reads too.
- `AwardTrip` runs when a trip is closed (`ShipmentMoved`), and `loyalty:count` runs it again every night for closed
  trips without points, so a queue that was down costs nobody a point. The database allows one line for each trip and
  reason, so counting twice changes nothing.
- The points go to the person who drove, also when they drive for a cargo company.
- **Nothing is earned by speed or hours**, now or later: that would push tired drivers.

| Reason (*all amounts open*) | Points |
|---|---|
| A closed trip inside Iraq | 10 |
| A closed trip across a border | 20 |
| Seals whole, weight as loaded (within the shortage we allow) and the receipt photographed | 5 |
| A trip that was on the road on an Eid day | 15 |
| A driver they brought closed their first trip | 20 |

## 2. Levels come from trips, not from points

- The level is the number of trips closed in the last 12 months, worked out when it is needed. Spending points never
  costs a level. Bronze, silver, gold and platinum start at 0, 6, 15 and 30 trips (*open*).
- What a level gives is a line of text that the owner writes, and one thing the system does itself: **new loads open to
  it earlier** (10 minutes for silver, 30 for gold and platinum, *open*).
- `loads.public_at` says when a load is open to everybody. `Eligibility` refuses a driver who comes too soon with
  `Refusal::NotYet` and the time, in the app, in the bot and in a company's account, because all of them take places
  through the same action. The app counts down and opens the button by itself. Our staff are never held back, and can
  switch early access off for one load.
- **Fair use**: a driver who cancelled late or did not come three times in 90 days (*open*, 0 switches it off) goes ahead of
  nobody until the oldest of the three is 90 days old. Points and level stay. Only what the driver did counts, not a place
  their company gave up, and an excuse our staff accept takes the line away at once. The app says until when, and that a
  good reason can be told. It is worked out when it is needed (`Standing::$heldUntil`), so nothing has to be reset.

## 3. A reward is a request that our staff handle

- `ChooseReward` takes the points at once, with the driver locked, so they cannot be spent twice. Our staff approve and
  hand over, or refuse with a reason. Refused or called off, the points and the stock go back.
- The points and our cost are copied to the request, so a later change of the reward changes no old one.
- The page of requests shows what the owner asked about: points in the drivers' hands and what they would cost if all
  were spent, the cost this year, and the cost for each closed trip.

## 4. Bringing a driver

- Each driver has a link with a code. The new driver's app keeps the code until they sign in with their phone, and it
  counts only for a file that has not been sent in yet. The inviter gets points at the new driver's first *closed* trip,
  so inventing drivers earns nothing. The inviter sees only how many they brought, never who.

## 5. Counted from the start, shown when the owner opens it

- Points are counted from the first closed trip, while the program is closed. Drivers see nothing until our staff open it
  in Admin › Driver loyalty › Loyalty program (*open*: when, and with which rewards). Early drivers find their points there.
- Everything in this record that is an amount, a name or a date is a setting. Eid dates are entered each year, because
  they are announced and not calculated.
