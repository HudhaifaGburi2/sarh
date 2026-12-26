# ADR 0010: Reading the driver's paper form from a photo

- Status: accepted by the owner in outline; the points marked *open* are not confirmed
- Date: 23 December 2026
- Context: most drivers do not use apps. The owner asked that they photograph the paper form,
  that a language model reads **every** row, that Pydantic validates the answer, and that the
  driver corrects what is wrong. The form is required; the photos of the national ID, driving
  licence, سنوية and passport are optional.

## 1. The driver's path

Sign in, photograph the form, correct what is asked, choose products and countries, send.

- **We ask only about doubts**: a required row that is empty, a row the reader could not make
  out, or a value that breaks a rule. Everything read is shown and can be changed.
- **The photo stays whatever happens.** If it cannot be read, the driver takes another or types
  the rows. Typing never replaces the photo.
- **An owner who is not the driver is not a mistake.** The owner row decides whose truck it is:
  the driver's, a partner cargo company's (same name) or someone else's.
- **The phone on the form is stored as written**; the number confirmed by code is the account.
- **The licence's photo is read too**, because its number and expiry date are not on the form.
  Without doubts it asks nothing. Staff can approve without them; the page warns that they are
  missing. *Open.*
- **The four optional photos can be added after sending**, until each has one. The driver cannot
  replace what staff may already have seen.

## 2. Pydantic beside Laravel

`reader/` is a small Python package in the same image, in its own virtual environment
(`/opt/reader`). A Laravel queue job starts it once per photo, with JSON in and JSON out.

- **Why not a second service**: nothing to deploy, watch or secure separately. A photo takes the
  provider several seconds, so starting Python costs little beside it.
- **Two layers of checks.** Pydantic turns the provider's answer into typed rows (12 digits, real
  dates, plate, chassis number) and names each problem. Laravel then applies the same rules as
  the typed form, with what only it knows: duplicates, expiry, partner companies. Pydantic's
  doubts become questions; Laravel's rules refuse.
- **The provider is not told the formats.** Told that an ID has 12 digits, a model may add one to
  an 11-digit number. It copies what it sees, and we compare.
- **The provider is replaceable**: `Provider` in `reader/sarh_reader/providers.py`, chosen by
  `SARH_READING_PROVIDER`: OpenRouter (section 6) or Claude.

## 3. Data

- **All 24 rows of the form are stored**, including the mother's and wife's names and the ration
  card, at the owner's request (this replaces "not collected" in ADR 0009). The private ones are
  encrypted in `driver_private_details`.
- **What was read waits in `driver_readings`, encrypted, until the driver, or our staff, confirm it.** Then the
  values are erased. Only the names of the rows the driver changed stay, for the reviewer.
- **Only the photos of the form and the licence leave the server**, after the driver agrees on the
  same button that takes the photo; the time is stored. The other photos are never sent.
- **No value is ever logged**: a failed reading keeps a reason, not what was read.
- **The provider's key is given only to the reader's process**, never on its command line.

## 4. Limits

Ten photos a driver a day and `SARH_READING_PER_DAY` (300) in all, because each costs money.
Beyond them, or without a key, the photo is kept and the driver types. Readings have their own
queue (`papers`), so they never hold up codes or e-mail.

## 5. Not known yet

- No real form has been read: there was no key when this was built. Before opening to drivers,
  read ten real forms on staging and compare every row (runbook 1.10).
- Handwriting in Arabic is the risk. The check screen exists because of it.

## 6. Added on 26 December 2026: OpenRouter, and a file that fills itself

The owner asked for reading through OpenRouter with a cheap model that reads well, held to Pydantic,
and for the driver's file to fill itself when the answer is right.

- **OpenRouter is the default provider**, with `google/gemini-3.8-flash`. In independent tests of November 2026
  it was among the best at printed Arabic (1.9% wrong characters, arelion.dev) and the best at handwriting (0.9%,
  English only, chronexa.io). Nobody published a test of Arabic handwriting: ten real forms decide. At about
  0.8 USD per million tokens in and 4 out, a form costs roughly one cent. `SARH_READING_MODEL` changes the model.
- **Only hosts that keep nothing**: every request asks for zero data retention, no training, and a host that holds
  the answer to our schema. A model without such a host fails with 404; the photo goes nowhere else.
- **A form without a doubt fills an empty file at once.** All rows must pass Pydantic and our own rules.
  The driver is still shown the rows and can correct them, and staff still approve. A file that already has its
  details changes only when someone confirms.
- **With a doubt nothing is filled.** The driver is asked in the chat, or staff open "Check the form" on the
  driver's page: the photo beside the rows, the doubtful ones marked. Each opening and each confirmation is logged.
- **The driver's page says why a form was not read** (no key, key refused, no credit, limit, not a form) and
  has a button that reads the photo again.
