# ADR 0009: Phone sign-in, drivers and the driver app

- Status: proposed (the owner has not confirmed the points marked *open*)
- Date: 23 December 2026
- Context: the owner's transport plan. Drivers register and take loads, merchants follow
  their requests, manufacturers and cargo companies come later. This is phase 1.

The plan was written before this code was read. It is built here as an extension of the
platform, so it differs from the plan in the ways below.

## 1. Accounts

- **One `users` table.** The spec planned a separate `client` guard. Instead, a user is staff
  (has a role), a driver (has a `drivers` row), a member of a company (`organization_user`),
  or both of the last two. *Open.*
- **Phone and code for drivers and merchants; e-mail, password and two-factor for staff.** A
  phone number never opens an account with a staff role: one stolen SIM must not open the
  admin. *Open.*
- **Codes**: six digits, 5 minutes, 5 attempts, stored as a keyed hash. One a minute and 5 an
  hour per phone, 60 an hour per address (mobile operators share addresses), 500 an hour in
  all, because each costs money.
- **One interface, `OtpChannel`**, with WhatsApp and, outside production, the log. SMS can be
  added when a provider is chosen.
- **A new code every 30 days**, as the owner decided. The date of the last sign-in is checked on
  the server, so an old cookie does not help.
- **A typed phone creates nothing.** The merchant's company is made from the quotation request
  only after the code is confirmed; otherwise anyone could open an account in another's name.

## 2. Data

- `organizations` (merchant, manufacturer, carrier), `sites`, `vehicles`, `drivers`,
  `driver_private_details`, `driver_product`, `driver_destinations`. `quote_requests.client_id`,
  which nothing used, became `organization_id`.
- **ID numbers and address are encrypted, in a table of their own**, so lists never load them. A
  keyed hash of the national ID finds a second registration without decrypting.
- **Photos use the media library on the private disk**, which the nightly backup already
  includes. The plan's `files` table is not needed.
- **The trailer is a plate on the truck**, not a second vehicle.
- **Every row of the paper form is kept**, the mother's and wife's names and the ration card
  included, as the owner decided. ADR 0010 says how the form is read.
- **Approval needs the details of the paper form, not every photo**: staff may have seen the papers in person.
  The page lists what is missing. The app needs one photo, the paper form; the national ID,
  licence, سنوية and passport are optional and can be added later. So are the truck's insurance, and for
  a truck that belongs to someone else the owner's written permission. Staff see a warning when that
  permission is missing. A date that was given and has passed (سنوية, licence, insurance, and the passport
  for loads abroad) keeps the driver from new loads until it is renewed. A date we never got does not.

## 3. The driver app

- **Blade and Alpine, not Vue.** The plan proposed Vue. Alpine is already here, and the app
  shares the site's tokens, components and language files. The script is about 21 KB gzipped.
  If offline trips in phase 2 outgrow it, only `resources/js/driver.js` changes: the API stays.
- **Outside the locale prefix**, at `/driver`, so the app has one scope and one service worker.
- **The page holds no personal data.** The service worker keeps the page, script, styles and
  fonts, never `/api`. The phone remembers the name, plate and status, and forgets them on
  sign-out.
- **ID numbers go back masked and photos only as "received"**, so a lost phone does not hand
  over the driver's papers.
- **After sending, only products, countries and availability change from the phone.**

## 4. Drivers from Syria (24 December 2026)

Syrian trucks load in the Mosul area, only as flatbeds (jumbo bags and barrels), never tank trucks.

- The driver says first where they and the truck are from: one answer for both, Iraq unless changed
  (`drivers.country_iso3`). It can change until the file is sent, and staff can always change it.
- `App\Drivers\HomeCountry` holds what follows. A Syrian has no governorate and no 12-digit ID: we take
  5 to 20 letters and digits. The plate is one field, "123456_81". The other rows are the same.
- `vehicles.body` is `tank` or `flatbed`. A Syrian truck is always a flatbed; an Iraqi driver chooses,
  because the paper form does not say it.
- The reader still knows only Iraqi formats. Its doubts about those five rows are ignored for a Syrian.
- Not confirmed yet: which papers a Syrian driver carries, and whether they fill in the same form.

## 5. The API

- `/api/v1`, with the site's session cookie and CSRF token. Sanctum waits for the first partner
  that needs a token.
- No route takes a driver's id: there is only "me".
- `docs/api/openapi.json` describes it, and a test compares it with the routes.

## 6. Left for phase 2

Load announcements, shipments, البوجر, panels for companies and manufacturers, app
notifications, and reminders before papers expire (the admin has a 30-day filter now).

Migrations only add tables and columns and rename an unused one, so the previous release keeps
running during a deployment.
