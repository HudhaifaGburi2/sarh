# ADR 0015: news on the phone, working without internet, and late trucks

- Status: accepted by the owner in outline; the points marked *open* are not confirmed
- Date: 23 December 2026
- Context: a driver is on the road, often without internet, and does not open an app to see whether
  something is new. The office does not want to call every truck to know which one has a problem.

## 1. News: one list, and a phone that may ring

- What happens to a driver without their own tap becomes news: approved or sent back, a new load, a place
  that came free, a trip given or cancelled, a certificate to photograph again, a payment, a changed fee,
  a paper that runs out. `TellDriverInApp` listens to the events and writes `DriverNews`. The actions know
  nothing of it, as with the WhatsApp bot (ADR 0011).
- News always goes to the list in the app. It rings the phone (Web Push) only when the driver allowed it
  there. Android rings also when the app is closed. An iPhone does so only for an app on the home screen.
- The same news is told once: its id is made from the driver, the kind and the thing it is about.
- Between 22:00 and 07:00 no phone rings. In the morning it rings only if the driver has not read it
  meanwhile and the load is still open.
- A phone's screen is seen by others. The text names the product and the towns, never the pay, the
  customer or the site.
- Our question comes before the browser's, because a "no" to the browser is final. "Later" is a week.
- We write to the address a browser gives us, so only the push services of Google, Mozilla, Apple and
  Microsoft are accepted: never an address inside our network. Three phones for each driver at most.
  A phone belongs to whoever is signed in on it: it is sent again each time the app opens, and taken away
  at sign-out.
- Web Push is free and needs no account with anyone, only a key pair of our own. A native app would need
  two stores and two more accounts.

## 2. A step is never lost for want of internet

- Every step and photo of a trip is first kept on the phone (IndexedDB, `resources/js/driver/outbox.js`),
  then sent, one after the other in the order they happened. The screen goes on at once.
- Each carries its own Idempotency-Key and the time it happened. When the answer is lost it is sent again
  and counts once.
- The server decides. Until it answers, the screen shows the trip as it will stand, with "not sent yet" on
  each step. For that `/me/trip` sends the buttons of the whole road (`road`). When we refuse a step, for
  example because the office cancelled the trip, it is taken off the phone and the driver reads why.
- It is sent when the internet is back, when the app is opened, and each minute while it is open. A closed
  app cannot send. On Android the phone then says "The internet is back, open the app".
- What needs an answer at once works only with internet: taking a load, waiting for a place, giving up a trip.
- What waits belongs to one driver and is kept for 14 days, the oldest time the server accepts. A driver
  cannot sign out with unsent steps. Signed out by us, the steps go out when the same driver signs in again.

## 3. Trucks that are late

- Late is a truck that has not arrived at its loading site after the last loading day, or one on the road
  that nobody heard of for 24 hours (*open: 24*): no step, no place and no note. A note from staff counts,
  so "called, waits at the border" keeps it quiet for another day. Money does not.
- `trips:tick` rings the office's bell once for each delay. The tab "Late" lists them.
- Papers: the driver is told 30, 14 and 3 days before the licence, the سنوية or the passport ends.

## 4. The map of trucks

- Admin › Transport › Truck map shows the last place of every truck on the road (ADR 0014, 3). It is not
  live, and says so.
- Leaflet draws it from our own files, over country borders of our own (Natural Earth). The pictures of
  roads come from OpenStreetMap, whose servers see which part of the map staff look at, and never a truck.
  `SARH_MAP_TILES` chooses another service, and empty keeps the borders only. OpenStreetMap allows light
  use: with many people on the page all day, take a paid service. The security policy allows
  the address on this page alone.
