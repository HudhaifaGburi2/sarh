# ADR 0018: customs clearance (التخليص الكمركي)

- Status: accepted by the owner in outline; the points marked *open* are not confirmed
- Date: 23 December 2026
- Context: the owner wants to clear trucks with our own broker instead of paying others at the crossing, and
  expects that to save about 200 USD a truck. What costs time and money there is a paper that is missing when the truck
  arrives, and nobody knowing whose turn it is.

## 1. One file for a truck, a border and a direction

- `customs_clearances` holds a file for each truck at one crossing in one direction (export, transit, import), because
  each of them is a declaration of its own. The database allows no second one.
- A load and a shipment have an optional border (`border_site_id`). When it is known, the file opens by itself when the
  driver takes the trip, so the papers are collected while the truck is loading and not at the crossing. Otherwise our
  staff open it on the shipment's page.
- Steps: collecting → declared → customs ask / rejected → cleared. `ClearanceStatus::next()` is the only place that says
  what may follow what. Only our staff can take back "cleared".

## 2. Papers are gathered, not copied

- A file shows the papers of its order (a contract is uploaded once for all trucks), of the truck (invoice, packing
  list), the بوجر from the trip, and the passport, licence and registration from the driver's file. Nothing is copied, so
  a photo the driver renews is the new one here too, and deleting a driver's file leaves none behind.
- Which papers a file should have is a setting (*open*). We found no official list for exports from Iraq that we could
  rely on: the first list has to be checked with the broker for each crossing.
- The whole file can be downloaded as one ZIP: an Excel sheet with everything to declare, and the papers, numbered.

## 3. The broker has an account like other companies

- A broker is an organization of its own type and uses the account area of ADR 0016. It sees only the files given to it,
  what to declare, and the papers. It says when a truck is declared, what customs ask, and when it is cleared, with the
  same actions our staff use.
- It never sees what clearing cost us before.
- **The driver's own papers and numbers are shown to the broker only while the file is open.** Each opening and each
  download is logged. The privacy page tells the driver.
- Without a broker the same steps are done by our staff in the admin.
- *Open*: the broker is not told by the system about a new file. Our staff press a button that opens WhatsApp with the
  message written. An automatic message needs a template approved by Meta.

## 4. Customs and trips do not know each other

- `FollowCustoms` listens to both: a truck that stands at the border goes on to "customs cleared" when its export file
  is cleared, whichever comes first. The driver gets urgent news and a card with the number of the declaration and the
  broker's phone. A driver can always say "I crossed the border": a late click in an office never holds up a trip.
- The office hears only what makes a truck wait: customs ask or refuse, a truck at the border whose file is not ready,
  and a cancelled trip whose declaration has to be withdrawn.

## 5. What it saves is counted, not assumed

- The cost before is a setting (*open*: only the owner knows it) and is copied to each file when it opens, so changing
  it does not change the past. The saving is that minus what we paid, for cleared trucks where both are known. The page
  shows this year's sum, the average for a truck, and the usual time from declaring to cleared.

## 6. A government system later

- `Declaration::of()` is the one place that says what is declared, in the order of a declaration. The broker's page, the
  Excel sheet and one day a link to the customs' own system read it there. `external_ref` and `payload` are kept for the
  number and the answer of that system.
- There is no connector and no interface for one yet. We know of no system open to us, and an interface written for an
  unknown system would be a guess.
