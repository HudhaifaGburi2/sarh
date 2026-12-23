# ADR 0014: delivery, the driver's pay and the truck's place

- Status: accepted by the owner in outline; the points marked *open* are not confirmed
- Date: 23 December 2026
- Context: a trip ends when the customer signs a receipt. The office then has two questions: did
  everything arrive, and is the driver paid? In between, everyone asks one more: where is the truck?

## 1. The receipt ends the trip, a person confirms it

- At the customer the driver photographs the signed receipt. That is the last step: the trip becomes
  "Delivered" and the truck is free for a new one. A driver the customer gave no paper says so after a
  second question, and the office sees "no receipt".
- The receipt is kept, not read by AI. Every customer has another form, and the few numbers on it are
  typed once by the person who compares them.
- Staff then confirm what arrived: the received weight, the seals, a note. The shortage is worked out
  from the confirmed بوجر, never from the plan. More than 0.5% is marked in red (*open: 0.5%*). It
  marks, it does not stop anything: what a shortage costs is decided by people.
- A shipment is closed by staff, and only with a confirmed بوجر (where the place gives one) and a
  confirmed delivery. After that nothing on it changes, except what is still owed to the driver.

## 2. Money is a list of payments, never a number someone edits

- `driver_payments` holds one row for each payment: amount, currency, way, date, reference, who wrote
  it. A mistake is voided with a reason and stays visible. Nothing is deleted.
- `PayDriver`, `VoidPayment` and `ChangeFee` are the only code that touches money. They lock the
  shipment first, so two people paying at once cannot pay more than the fee. The form carries a key,
  so a double click pays once. The database also refuses an amount of zero or less.
- Amounts are strings and bcmath, never floats. A payment is in the fee's currency, and totals are
  shown for each currency alone: we do not convert dollars and dinars.
- An advance before the delivery is an ordinary payment. The driver sees "part paid".
- A trip can be closed while the driver is still owed (*open*), because the two are finished by different
  people on different days. The list "Pay due" keeps it in sight.
- When a truck belongs to a cargo company the pay goes to the company. The driver's app says so and shows
  no amount as owed to the driver.
- Merchants never see what a driver earns.
- **The driver says how they want to be paid** (cash, an exchange office, a card, a bank account) in the
  app under "My pay". The number, or the name of who collects a transfer, is encrypted with their other
  private details. The app shows the last four digits of a number and a name in full. The form that records
  a payment shows all of it only to staff who may see private details, and each time is logged; others see
  the end. It is never copied into the payment.
- A number that was changed in the last 14 days is marked "call them before you pay": whoever holds the
  driver's phone can change it. Who drives for a cargo company is not asked.

## 3. Where the truck is, and no more than that

- The app is a web app and cannot follow a phone in the background. It sends the place with each step,
  and at most every 15 minutes while it is open. We say this to the driver and to the office, and do not
  call it live tracking.
- The phone asks for permission at the first step. A driver who says no works on as before.
- A place is accepted only from the driver of that trip, from the loading site until 15 minutes after the
  delivery. Before and after, the server refuses it, whatever the app sends.
- 90 days after the delivery `trips:forget` deletes the places, also from the history's steps. The steps
  themselves stay.

## 4. For the next parts

`DeliveryConfirmed` and `DriverPaid` are dispatched after the commit. Notifications, the WhatsApp bot
and the loyalty points listen to them; none of them is called from the actions.
