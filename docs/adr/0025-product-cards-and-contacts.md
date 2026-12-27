# ADR 0025: Product cards that take the request, and one list of contacts

- Status: accepted by the owner; the points marked *open* are not confirmed
- Date: 26 December 2026
- Context: the owner wants three cards on the products page, for bitumen 60/70, sulfur and crude oil. The client chooses
  the spec on the card, asks for a quotation at its bottom, gives their WhatsApp number, and goes on in WhatsApp with the
  bot. Everything on the cards is to be controlled from the admin, and every request should make the company's list of
  contacts richer.

## Decisions

- **A card is a published category.** Its picture, texts, choices (`product_categories.choices`) and packing are edited
  in the admin, and a new published category is a new card. Without choices of its own it offers its published grades.
- **A choice is what the client asks for, never a promise**, as in ADR 0024. When it names another standard than the
  grade's, the request does not carry the grade's limits: those of ASTM D946 are not those of IS 73.
- **A card is a plain form** that goes to `/quote` with what was chosen, so it works without JavaScript and with the page
  cache. With JavaScript the quote sheet opens instead, already filled in.
- **The form asks for the WhatsApp number first**, then name, company and country. The dial code follows the browser's
  time zone. The destination is now optional; it and the rest can be asked in the chat.
- **The request is saved before WhatsApp opens**, so nobody is lost who does not press send there.
- **It goes on with the bot** (`SalesSettings::$quotes_to_bot`, on by default), but only when the bot really answers: the
  feature is on, the simulator is off and its number is in the bot's settings. Otherwise it goes to the sales number.
  The message holds only the product and the number of the request.
- **The bot finds the request by its number** (`ConfirmOnWhatsApp`). It shows what is in it only to the phone it was sent
  with. Anyone else gets a person, in the same words as for a number that does not exist, and staff find a note with the
  other phone: often it is the client, who mistyped their number.
- **One contact for each number** (`contacts`, written only by `KeepContact`), with what they asked for, from the website
  and from the bot, and everyone who asked before. A number typed on the website changes nothing of a contact that was
  confirmed in WhatsApp. Spam makes no contact.
- **Offers need their own yes**: a separate box, never ticked beforehand and never required. Without it a contact is only
  written to about their request.
- **`php artisan sarh:products` prepares the live site**, once, instead of a migration: it writes texts and publishes, and
  the owner says when. It leaves cards that staff changed, and hides other grades only with `--only`.

- **What is sold is one setting** (Settings › Sales, "What we sell"). A product that is not ticked is hidden on the site
  (`ProductCategory::scopePublished()`) and in the bot (`ProductFamily::sold()`), for quotations and for drivers who register.
  Nothing is deleted, and an old button or link to it asks again. The owner hid crude oil this way (2026-12-26); staff still see
  all products in the admin.
- **The pictures of a card are swiped**: its main photo, its own photos, then those of the grade it shows, at most eight. A tap
  opens them full screen.
- **`/products` is a page in Admin › Pages**, so staff write its words and the blocks under the cards. The block "Photos from our
  sites" shows the photos of the page, either those of the type Lab or all the others, and is hidden without one. The page has it
  twice: our sites, then bitumen testing. Only real photos belong in it.

## The phone field

`x-phone-input` is the one phone field of the website: a change there reaches every form. A flag and dial code open a list to
search in by Arabic or English name, common short name or code; it fills the screen on a phone. A whole number that is pasted or
filled in by the browser chooses its country by itself. Forms get one international number, or keep the country in a property of
their own (`country="phoneCountry"`), as the request form does because the company's country follows it.

The countries come from `DialCodes`: ICU and libphonenumber, no list of our own. The flags are small WebP files drawn from
flag-icons (MIT) with `npm run flags`, about 1 KB each: Windows shows no flag emoji. The admin has a field of its own.

## The specs

The limits of ASTM D946 as listed in the laboratory report the owner chose as the source. Only the limits are published:
no result, and nothing that names a report, a laboratory, a client or a cargo.

A card can also have one line about inspection (`inspection`, written by staff). By the owner's decision it says that SGS reports are
issued. It never says that a product is certified, and there is no logo.

A report is issued for every new contract, or every two months with the same client, and less often for sulfur. No text of the site, the
bot or an advertisement promises an inspection or a certificate for every shipment, cargo or batch (`InspectionClaimsTest`). The first texts of the home,
quality and product pages did; a migration corrected those that staff had not changed.

The sulfur has the rounded results of one tested sample that the owner sent, in lumps and powder. They are marked typical
wherever they stand, because no limit or standard came with them. The company sells
lumps and powder, not granular sulfur. Crude oil has none: it is hidden.

## The pictures

Real ones, all from the owner: sulfur at the site, stills from videos of bags being filled and stored, and tools and steps of
laboratory tests on bitumen. They are 520 to 1024 pixels wide, so larger ones are welcome. No one in them can be recognised, and
neither the pictures, their files nor their texts name a company or a place. Captions of tests say what is tested, not whose
laboratory it is. Two others (bitumen, crude oil) were
made on a computer for this site and are captioned "Illustration": they are not photos of the company's cargo or places.
Staff replace them in the admin.

## Open

- The limits we can promise for sulfur. Before crude oil is shown again: its specifications and which kinds can really be supplied.
- The privacy page has a new part on contacts and offers, to be reviewed by the company's lawyer with the rest.

## Who is signed in

The request form starts with what is in their own account (`KnownDetails`): number, name, company and country, all of which they can change. A
number typed after Google is proven by nobody (ADR 0031), so nothing is looked up by it, and a request sent with it opens no more than one a guest
sends. What the browser remembers from the last request is used only for who is not signed in. The page cache keeps pages of guests only.

## A page that was open during an update

The form is loaded when the sheet opens, so an open page can get a new form with its old script. `x-fresh-page` compares the build of the
form with that of the page (`<meta name="build">`), loads the page again once, and opens the sheet with what was chosen. Its script is in the form
itself, because the page that needs it has the old files. It also works in pages opened before this step.
