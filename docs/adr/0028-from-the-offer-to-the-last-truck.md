# ADR 0028: From the offer to the last truck

- Status: the owner asked for the chain to be checked end to end; the choices marked * are ours and not confirmed
- Date: 26 December 2026
- Changes: ADR 0012 (an order's status), ADR 0027 (the serial of the next offer)

The chain is request › offer › contract › order › load › driver's place › shipment › بوجر › delivery. From the order on, the database held
it together. Between the offer and the order it hung on a number typed by hand, and an order's status had no effect on its trucks.

## The contract's number

- The numbering guide says that an offer that becomes a contract keeps its country and serial. `ContractNumber` proposes that number from
  the offer and refuses one that differs from it, that another client has, or that is no number of ours. It says which.
- Several orders may be of one contract: of one client, and with the number written the same.
- * An order may have no contract number, and orders from before keep what was typed.
- Requests from the website have the number of an offer too since 27 December 2026 (ADR 0027). Older ones are numbered `QR-`: there the number of the
  contract is typed, and checked for the rest.
- The next offer goes on after the highest of: its own count, the serial in the settings, the serials of contracts.

## An order's status

- `RunOrder` changes it, with buttons on the order's page. The status is no longer a field of the form.
- **Cancelled**: announced loads and drafts are cancelled, trucks not loaded yet stand down with the reason, loaded ones finish. * It is the
  rule that a cancelled load has already.
- **Completed**: by a person. * It is not done by itself, because the last tons are seldom exact: the bell says when every truck
  has delivered and less than half a truck is missing. It is refused while a truck is on its way.
- No load is announced and no truck started for an order that is not confirmed or in progress. It is asked with the order locked, so a driver who
  presses in the second of the cancelling gets no trip, or one that is cancelled with the rest.
- All loads of the order are locked first, in the order of their numbers, then the order, then places and shipments.

## Tons

- Left to send is what was ordered, less what is on trucks (the loaded weight once it is known, the plan until then) and what is announced
  without a driver.
- * More than was ordered is a warning, never a refusal: the last truck is seldom full. It is given from one whole truck too many.
- A truck carries the product of its order. Client and product are fixed once a load or truck has gone out. The destination of a truck may differ:
  a trader may have it brought to their own client.
