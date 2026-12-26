# ADR 0026: Phones and tablets first

- Status: accepted for the direction (the owner: most clients come by phone); the choices below are not each confirmed
- Date: 26 December 2026
- Context: every public page was checked in Arabic and English at 320, 390, 820, 844 (sideways) and 1180 pixels wide.

## Decisions

- **One bar under the thumb** (`x-thumb-bar`, below `lg`): Products, WhatsApp, "Request quotation". The floating WhatsApp button
  covered specs and form fields there, so it stays for wide screens. The bar goes away while the page shows the same buttons
  itself (`data-page-actions`), and for the menu and dialogs. A page whose own button carries what the client chose does not get
  it (`:bar="false"`): the product cards, a grade with its own bar, and the form. On the cards the floating button stays, and
  moves away while reading down.
- **The hero opens with the mark's landscape** (`x-motif.sunrise`) when it has no photo. The sun rises once, in CSS, and stands
  still under reduced motion. No picture is downloaded for it. A photo set in the admin takes its place.
- **The language switch is in the header at every width.** Visitors land on Arabic by default, and foreign buyers would have had to
  open a menu they cannot read.
- **Fields are 16px below `lg` and on touch.** iPhones zoom into anything smaller and stay zoomed.
- **The request sheet opens at 60%, but at 95% on screens shorter than 760px**, where 60% left hardly a field in view.
- **New breakpoint `tablet:` (720px)** for upright tablets, which are narrower than `md` (860px), and the variant `short:` for a
  phone held sideways.
- Arrows of the photo and grade rails are hidden on touch, where one swipes.

## Speed

Measured on the live site with 1.6 Mbit/s, 150 ms delay and a processor four times slower: 264 KB for the home page, first
text after 1.3 seconds, largest text after 1.9. This step adds about 1 KB and no picture.

## Checks

`tests/Browser/PhonesAndTabletsTest.php` keeps this: no page slides sideways at any of the sizes, fields are 16px, and the bar comes
and goes. A hidden label (`sr-only`) inside a row that swipes needs a `relative` parent: without one it widened the whole page.
