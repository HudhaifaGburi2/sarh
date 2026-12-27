# ADR 0005: Quotation requests and the WhatsApp flow

- Status: accepted
- Date: 20 December 2026
- Context: `docs/website-build-prompt-and-vision.md` (v1.1), delivery step 5

Step 5 adds the quote sheet, the `quote_requests` pipeline, the WhatsApp message and link,
the `/m/{hash}` photo links, staff notifications and the quote screens in the admin. This
record covers where the build differs from the spec, or where the spec leaves a choice
open, and why.

## 1. One form, loaded the first time the sheet opens

The form is one Livewire component, `App\Livewire\QuoteForm`, used in two places:

- **In the quote sheet**, on every public page except `/quote`. The sheet is `x-drawer`
  with snap points. The form inside it is `lazy`: a closed `<dialog>` is never in view,
  so the form loads the first time the sheet opens, and pages that never open it pay
  only for an empty dialog.
- **Inline on `/quote`**, for links opened in a new tab, shared, or bookmarked.

Every "Request quotation" link is a plain link to `/{locale}/quote?product=…&photo=…`. A
click handler in `resources/js/quote.js` takes those clicks and opens the sheet with that
grade and photo instead. It runs in the capture phase, before the link's own handlers.

Two things had to change so the handler sees the click:

- `x-button` no longer adds `wire:navigate` to links to `/quote`. Livewire's navigation
  starts on mousedown and changes page on mouseup, before any click handler runs. The
  footer's quote link lost its `wire:navigate` for the same reason.
- The phone menu closes when a dialog opens. Its focus trap makes the rest of the page
  inert, and that would include the sheet.

The lightbox closes itself when the sheet opens, so its "Request quotation for this"
link works too.

## 2. Livewire updates carry the locale

Livewire matches the page's route again on every update. Here it re-runs the route
middleware ("persistent middleware") and refuses the update with a 404 if the route is not
the one recorded at render.

mcamara registers the localized routes under the current request's first URL segment. An
update posted to `/livewire-…/update` therefore has no `ar/products/{category}` route to
match, and every update from a public page failed. This includes the step 4 filter chips,
on a real server.

Feature and browser tests did not catch it. Pest's browser server runs inside the test
process and registers the routes once, with the locale under test.

`routes/web.php` now registers the update endpoint under the request's locale prefix
(`/ar/livewire-…/update`):

```php
Livewire::setUpdateRoute(fn ($handle, $path) => Route::post($path, $handle)
    ->middleware('web')
    ->prefix(LaravelLocalization::setLocale()));
```

Updates now also render in the page's language. Admin pages have no locale segment, so
their endpoint keeps the plain path. A feature test checks the prefix; the browser tests
submit the form and use the filters through it.

`php artisan route:trans:cache` caches one route file per locale. Each file carries its
own update route, so this works with cached routes too; step 8 checks it on the server.

## 3. Phone numbers: a country code select and libphonenumber, not intl-tel-input

The spec names intl-tel-input. The form uses a country code select ("+962") next to the
number instead, and `propaganistas/laravel-phone` (libphonenumber) validates the number
and stores it in E.164.

- The code follows the chosen country until the visitor picks another one.
- A number typed with "+" needs no code.
- Country names come from ICU in the page's language (see 4), so the list reads properly
  in Arabic.
- intl-tel-input brings its own copy of libphonenumber for the browser (its `utils.js`,
  about 250 KB) and flag images, for one field.
- The server's check is the one that counts either way; the browser only formats.
- Arabic-Indic digits (٠٧٩…) and separators (٥٬٠٠٠) are turned into Latin ones before
  validation, for the phone and the quantity.

The select is a native `<select>` drawn under a label showing only the code. It opens the
platform's own picker on phones and works with the keyboard and screen readers.

## 4. Countries from ICU, by alpha-3 code

`App\Support\Countries` reads the country list from ICU through PHP's intl extension:

- the code mappings (alpha-2, alpha-3);
- the list of currently valid regions;
- the localized names, sorted with a Collator for the language.

There is no country list in the repository, the codes are ISO alpha-3 (`SAU`, never
`KSA`) as the spec asks, and the names follow the ICU version on the server. Flags are
optional in the spec and left out.

## 5. Opening WhatsApp: a window on desktop, a button on phones

The spec asks to open a blank window synchronously on click, then point it at `wa.me`
after the response, so popup blockers allow it. That is what happens on desktop
(`pointer: fine`). If validation fails, the window closes again.

On phones (`pointer: coarse`) the form shows the success screen instead, with "Open
WhatsApp" as its main button. A blank tab on a phone loads the `wa.me` web page in the
browser rather than handing over to the app. If validation then fails, the visitor is
left on a stray tab. A tap on a real link opens the app directly. That costs one extra
tap and avoids both problems.

Either way, the browser then posts a beacon to a signed, expiring URL
(`/quotes/{id}/opened`), which records `whatsapp_opened_at`. The URL is exempt from CSRF
because `navigator.sendBeacon` cannot send the token; the signature stands in for it.

## 6. References: a daily counter with a row lock

Changed by ADR 0027: requests now have the number of their offer, `SO-YYYYMMDD-CCC-NNNNNN-O`. Before that:
References are `QR-YYYYMMDD-NNNN`. The date is the day in Baghdad, so a request at
01:00 Baghdad time is numbered with that day, not the UTC one.

The number comes from a `reference_counters` row per prefix and day:

1. insert the row if it is missing;
2. read it with `SELECT … FOR UPDATE`;
3. raise it.

All three run in one transaction. Two requests in the same second wait for each other,
and a number is never reused, even when a request is deleted.

## 7. Messages: templates in the admin, empty lines dropped, notes shortened

The message to sales and the staff's first reply are templates in Settings › Sales
(`spatie/laravel-settings`), in Arabic and English. Each has a live preview filled from a
sample request and a "restore the original text" action. The first values come from
`App\Quotes\Templates` and the `SARH_WHATSAPP_E164` and `SARH_SALES_EMAIL` environment
values, so a server set up before this step keeps working.

The template splits the spec's "Terms … · Destination port …" line into two lines. A
line is left out when every placeholder on it is empty. An optional field the customer
skipped therefore leaves no "Payment:" with nothing after it. With both on one line, an
empty Incoterm would have left a broken line.

The message is kept under 1,500 characters by shortening the notes, the only free text.

WhatsApp, email subjects and link previews are plain text, so no markup can keep a
left-to-right value in order inside Arabic. Spec values and the phone number carry Unicode
isolates (U+2066 … U+2069) instead. Without them, "60–70" reads "70–60" and
"+962 7 9123 4567" reads "4567 9123 7 962+". `Product::keySpecLines()` adds them, so the
gallery captions, the request snapshot, the message and the `/m/{hash}` preview share one
rule.

`App\WhatsApp\WhatsAppChannel` is the interface the spec asks for. `WaMeChannel` builds
the links:

- `rawurlencode` for the text;
- digits only for the number;
- the contact page when no number is set, so no button is ever dead.

## 8. Spam: honeypot, rate limits, Turnstile when configured

The checks run in the spec's order: validate, rate-limit, Turnstile, store.

- **Rate limits:** 5 requests a minute per IP address, 20 a day per phone number.
- **Turnstile:** runs only when both `SARH_TURNSTILE_*` keys are set. They are empty
  placeholders in `.env.example`, so local development and the tests run without it.
  If Cloudflare cannot be reached, the request is refused, not let through.
- **Honeypot:** a filled honeypot is not thrown away. The request is stored with status
  "spam" and announced to no one: no email, no notification. A person whose browser
  filled the hidden field by mistake is still in the admin under the Spam filter.

## 9. `/m/{hash}`: signed short ids, previews for bots, a redirect for people

`/m/{hash}` is the media id in base 62 followed by a 4-character HMAC (`APP_KEY`).
Ids cannot be guessed or walked through, and the links stay short in a chat.

- **Link-preview bots** (WhatsApp, Facebook, Telegram, X, LinkedIn, Slack and a few
  others, by user agent) get a small page with Open Graph tags: the 1200 × 630 rendition,
  the grade name and its key specs. The page is `noindex`, with a canonical link to the
  grade.
- **Everyone else** gets a 302 to the large WebP.
- **Only photos of published records** are shared: the hero and gallery collections,
  never documents.

## 10. Admin: an Excel export that streams, and a board without a package

- **Export:** to Excel with OpenSpout, streamed straight to the browser, from the
  table's current filters or from the selected rows. Filament's own exporter needs the
  job-batch and export tables, a queue worker and a notification to collect the file.
  That is too much for a list that will stay in the thousands.
- **Board:** a resource page with one column per status. Cards move by native drag and
  drop, or by a status menu on each card for the keyboard and touch. Won and Lost show
  the last 60 days.
- **Dashboard widgets:**
  - requests today and in the last 7 days;
  - open requests;
  - won and conversion over 90 days;
  - the latest 10;
  - bar charts by status, product and country.

  The server health widget belongs to step 8.
- **Notifications:** new requests reach owners, admins and sales in the bell (database
  notifications, polled every 30 seconds) and the sales address by email, in Arabic. Both
  listeners are queued. Slack and Telegram, optional in the spec, are not built.
- **Access:** editors do not see quotation requests, which hold customer details. The
  new permissions are `quotes.view` and `quotes.manage` (owner, admin, sales) and
  `settings.manage` (owner, admin). A migration grants them on existing databases.

## 11. What is kept about the visitor

- The IP address is stored only as an HMAC hash, enough to spot repeat senders.
- The activity log records only the pipeline fields of a request: status, assignee and
  WhatsApp opened. It never records the customer's details.
- The campaign (`utm_*`) is the first one of the visit, kept in the session by
  `CaptureUtm`.
- The browser remembers name, company, country and phone in `localStorage`, as the spec
  asks, with "Not you? Clear them" next to the filled fields.

## Lesson

Pest's browser server runs inside the test process. Anything that depends on how a fresh
PHP process boots, such as the routes mcamara registers per request, passes there and
fails on a real server.

Before calling a Livewire feature done, exercise it once against `php artisan serve` with
a real browser (Playwright from `node_modules` is enough). That is how the 404 in section
2 was found.
