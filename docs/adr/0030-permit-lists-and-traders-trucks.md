# ADR 0030: البرقية, and traders who bring their own trucks

Date: 2026-12-26. Status: accepted by the owner in the project chat; the points under "Our reading" are ours.

## What the owner and the manager said

- A trader inside Iraq buys from us and sends their own trucks. They send an Excel file with the forms of their drivers, maybe 300
  for a load that needs 20 trucks. All of them get the security permit. Those among them who take a load are the ones the
  factory sees at loading, and from then on they are linked to the contract and tracked.
- The factory submits each trader's drivers on their own, and for each axis (المحور: Basra, Jordan, Syria) on its own.
- A driver may work with several traders, may belong to a company, and may be in the lists of several axes. Then they may load on
  any of them, after unloading. A name in one axis only does not load on another until the factory submits it there.
- A برقية lasts one month.

## Decisions

- **`permit_lists`: one trader, one axis, one factory**, with a last day. Draft › with the factory › valid › over. After its last day a
  list is over without anyone pressing anything. "New list with the same names" starts the next month.
- **`permit_names` keeps the form as the trader sent it**, encrypted, with a hash of the national ID. A driver is recognised by that hash, so a name
  counts whether or not the driver has an account, and the factory's file holds everyone.
- **The trader's file is read by its headings** (`TraderFile`, `FormColumns`): any order, common other words, extra columns, a title above. The
  same person twice is one name. Rows that lack something stay in and say what is missing. The uploaded file is not kept.
- **When the permit is given, drivers new to us get a file** (`RegisterDrivers`, in the queue) by the same rules as the paper form, and
  sign in with their phone. They are marked as a trader's driver: they take only the loads of their برقيات, until staff make them ours.
- **One rule for loading** (`Permits`): a name in a valid برقية of the same trader, factory and axis, valid until the last loading day. It holds in
  the app, the bot, for our staff and for trucks arranged by phone. It applies where the factory needs a permit (a switch
  on the site, off at first), for a trader's own trucks, and for a trader's driver.
- **The axis of a load is that of its destination**: Jordan and Syria by country, everything else Basra. Staff can set another on the place.
- **`orders.trucks_by`**: when the trader sends the trucks, only drivers of the trader's برقيات see and take the loads, whatever products and
  countries they chose. There is no fee from us and there are no loyalty points. The trader sees who drives.
- **The factory's page "Permit lists"**: company, axis, number of drivers, their file, who got no permit, and "the permit was given".
- **The privacy page** says that a trader may send us a driver's form, and what we do with it.

## Our reading, easy to change

- A برقية of one trader does not open the loads of another, nor our own stock. The same driver may be in the lists of two traders on one axis.
- The month starts on the day the permit is given.
- The last loading day of a load has to be inside the month, as with the driver's papers.

## Open

- How long the names of a برقية that is over are kept.
- The trader signs in and sends the file without our staff: the next stage.
- The new sentence of the privacy page is to be reviewed by the company's lawyer with the rest.
