# ADR 0013: بوجر, the loading certificate

- Status: accepted by the owner in outline; the points marked *open* are not confirmed
- Date: 23 December 2026
- Context: the manufacturer gives each loaded truck a numbered, dated paper, the بوجر: proof that
  the truck was loaded and may leave. Manufacturers work in Excel and will not learn a new
  system. The driver has the paper in hand and a phone. Staff today copy numbers from one to the
  other.

## 1. One certificate, two sources, one judge

A certificate reaches us as a row of the manufacturer's Excel file, as the driver's photo, or typed
by staff. All three go through `RecordCertificate`, which runs the same checks
(`CertificateChecks`) and leaves one live certificate on the shipment.

| Source | What happens |
|---|---|
| Manufacturer's row, nothing odd | Confirmed at once, the truck is loaded |
| Typed by staff, nothing odd | Confirmed at once |
| Photo alone | Read, then a person confirms it. AI never confirms alone |
| Row and photo that agree | Confirmed at once |
| Row and photo that differ, or anything odd | Waits in Admin › Transport › Loading certificates, with the reason |

- A photo never replaces what the manufacturer or staff wrote; it is only held against it. If a
  photo differs from a confirmed certificate, that goes back to a person. The truck does not go back.
- A photo nobody could read (no key, limit reached, no consent, provider down) makes an empty
  certificate that waits for a person, so there is one list to look at and nothing is lost.

## 2. What cannot be accepted, and what staff may accept

- **Never**: no number, date or weight; a date in the future; a number or a seal already used at
  this manufacturer; the same seal twice.
- **After a look**: an old date, a weight more than 15% from the plan (*open: 15%*), weight and
  litres that do not fit the product's density, more than the tank holds, another driver, truck or
  product, a tank without seals, an unclear photo.

A number belongs to its manufacturer: two manufacturers may both have a number 1. The sites of one
company share their numbers. The database holds both rules (unique number and seals among confirmed
certificates), so two people confirming in the same second cannot both succeed.

A certificate confirmed by mistake is voided with a reason. Its number and seals are free again, the
trip stays where it is, and cannot be closed until there is a right one.

## 3. The driver never waits for us

The driver arrives, loads, photographs the paper and drives on. Reading and checking happen behind
them. Only the shipment's "Loaded" and "Closed" wait for a confirmed certificate; when it comes
later, it is noted in the history without moving the trip back.

- A photo of something else is asked for once more. The second is taken as it is, for a person.
- After the photo is sent the driver can no longer cancel: the truck is loaded.
- Only places of the type "manufacturer" give a بوجر. At a port or a store the driver says "loaded"
  themselves. *Open.*

## 4. The Excel file is the manufacturer's own

- We send their own columns, in their order, right to left, with what we know filled in and what
  they fill in tinted. Two columns are ours: the time of leaving and the shipment's number.
- We take back that file or one of their own: columns in another order, other names for them, a
  title above, columns we do not know (kept and shown, not used), one column for all seals or one
  for each, Arabic digits, dates as Excel keeps them or as text.
- Weights are understood as written: `34.81`, `34810` and `٣٤٫٨١ طن` are the same load.
- A row is matched by shipment number, else by plate among the trucks waiting there. Between two
  that fit, we do not guess.
- Every row stands alone: the page after the upload says what became of each, with the reason. The
  same file again changes nothing.
- Read and written with OpenSpout, as a stream, up to 1,000 rows and 5 MB. What people typed is never
  written as a formula.

## 5. Reading the photo

As ADR 0010: the same Python reader with a new paper, `certificate`, the same consent and the same
daily ceilings. The driver is not asked about unclear rows: they are on the road. What was read
is encrypted, the photo is on the private disk, and staff open it through a page that checks who
they are.
