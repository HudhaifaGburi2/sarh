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

## The specs

The limits of ASTM D946 as listed in the laboratory report the owner chose as the source. Only the limits are published:
no result, and nothing that names a report, a laboratory, a client or a cargo.

The sulfur has the rounded results of one tested sample that the owner sent, in lumps and powder. They are marked typical
wherever they stand, because no limit or standard came with them. The company sells
lumps and powder, not granular sulfur. Crude oil has none until the owner sends its specifications.

## The pictures

The sulfur is a real photo from the site that the owner sent (768 pixels wide, so a larger one is welcome). The other two were
made on a computer for this site and are captioned "Illustration": they are not photos of the company's cargo or places.
Staff replace them in the admin.

## Open

- The specifications of crude oil, the limits we can promise for sulfur, and which kinds of crude can really be supplied.
- The privacy page has a new part on contacts and offers, to be reviewed by the company's lawyer with the rest.
