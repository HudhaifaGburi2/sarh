# ADR 0016: accounts for merchants, cargo companies and manufacturers

- Status: accepted by the owner in outline; the points marked *open* are not confirmed
- Date: 23 December 2026
- Context: merchants call to ask where their bitumen is, cargo companies take loads by telephone, and
  manufacturers send the بوجر by e-mail. Each can do it themselves on the website.

## 1. One account area on the website, not two more Filament panels

- The plan named Filament panels for these companies. We built `/account` on the public website instead
  (*open*): one page with three contents, chosen by the kind of company. They sign in with the phone and the
  code that merchants already use (ADR 0009). A panel would have needed a second sign-in, a second design
  and a second thing to learn, for people who come once a week and mostly by phone.
- Filament stays the tool of our own staff, with password and two-factor. No account outside our staff can
  reach it.
- A person belongs to one or more companies (`organization_user`). Staff add them in Admin › Transport ›
  Companies, and send an invitation that holds only the address of the page: the phone is the key.

## 2. Who sees what

`App\Partners\Partners` answers one question, "may this person open this company?", and every page and every
press of a button asks it again. Someone taken off the list, or a suspended company, is out at once, also on
a page that is already open. Another company's address answers 404, as if it did not exist.

| | Merchant | Cargo company | Manufacturer |
|---|---|---|---|
| Sees | orders, how much arrived, each truck with its stages, expected day, weights, number of the بوجر, receipt | open loads with the pay, its own drivers, their trips and what we owe | trucks sent to its own sites, with driver, plate and consignee; its certificates |
| Does | says what arrived and whether the seals were whole | takes a place for a driver, waits, answers an offer, cancels | writes the بوجر or sends the Excel file |
| Never sees | the driver, our supplier, any pay, the photo of the بوجر (*open*) | other companies' drivers, ID numbers, papers | the pay, the merchant's contacts, other manufacturers |

- Merchants see the photo of the receipt because their own people signed it. The بوجر names our supplier, so
  they get its number, day, weight and seals in our words.

## 3. The same actions as everywhere

- The pages call the actions of ADR 0012 to 0014 with `Source::Company` as the origin. The rules, the locks and
  the history are the same as for the app, the bot and our staff.
- A company decides for its driver, so the driver's own "I am available" switch does not stop it, and the
  driver is told (`DriverNews`, and WhatsApp when the bot is on). Every other rule holds, with its own words:
  "his licence has run out", not "your licence". A cancelled place counts as late as it does for a driver.
- What a merchant says about a delivery counts as confirmed (*open*), with a bell for the office, in red when the
  weight or the seals are not right. It cannot be changed by them afterwards. Our staff can.
- A manufacturer's certificate is checked like its Excel file. A number that was used stays in the form. A
  doubtful weight goes to our staff.

## 4. The day a truck should arrive

- A merchant is told a day only when we have a reason: the day our staff wrote on the shipment, or the median
  of the last 20 trips between the same two sites when there are at least 3 of them. Otherwise the page says
  that we tell them once the day is known. Once the day has passed it is no longer shown.
