# ADR 0029: One factory for each contract, and its drivers for the security permit

- Status: accepted by the owner; the points marked *open* are not confirmed
- Date: 27 December 2026
- Context: the factory gets a security permit (التصريح الأمني) for the trucks that load there. For it, it needs everything on
  each driver's paper form (استمارة السائق) and the company the driver loads for. Until now staff copied this by hand.

## A contract has one factory

- The owner makes each contract for one factory. All orders under it, their loads and their trucks are loaded there; a factory has many orders.
- `orders.loading_site_id` holds it, and `Orders\ContractFactory` keeps the orders of one contract number the same. There is no table of contracts:
  the number ties them together already (ADR 0028). With a contract number, the forms ask for the factory.
- `RunLoad` and `StartShipment` refuse another place, with the order locked. An order without a contract gets its factory from its
  first load or truck.
- While nothing has gone out, choosing another factory moves all orders of the contract. After that it is fixed.
- The factory's page shows an order as soon as the order names it, before any driver accepted.

## The drivers' file

- **One Excel file for a group of drivers** (`Drivers\DriverSheet`): a row for each driver, and the 26 rows of the paper as
  columns, in its order and words, in Arabic. In front stand a number and the company they load for. A test compares the
  columns with the form the reader knows, so a new row of the paper cannot be forgotten here.
- **Everything is text.** Excel then keeps all digits of an ID and the zeros in front, and nothing a person typed is a formula.
- **Two ways to it.** Staff make it from an order, a load, or drivers ticked in the list; they can change the company, choose the
  drivers and leave columns out, and see which rows of a form are empty. The factory finds it on its own page.
- **The factory's page** (`/account`, "Orders and drivers") shows each order with its company and the drivers who will load
  there. A driver is there from the moment they take a place, without staff doing anything.
- **Only what the permit needs, while it needs it.** The factory gets the file of drivers who load at its own sites and have not
  loaded yet. After loading, or when a trip is cancelled, a driver is no longer in it. The page itself shows names and
  plates, never ID numbers, phones or prices.
- **Every driver in every file is logged** (`exported_private`): who downloaded it, for which company and which columns, never the
  values. In the admin it needs the permission `drivers.private`.
- **Drivers are told.** The privacy page says that the factory gets the whole form, including the names of the mother and wife
  and the ration card, and why.

## Open

- Whether the permit is given for each order or each truck. Its state is not kept yet.
- The new part of the privacy page is to be reviewed by the company's lawyer with the rest.
