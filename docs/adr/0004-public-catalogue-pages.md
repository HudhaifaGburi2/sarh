# ADR 0004: Public catalogue pages

- Status: accepted
- Date: 20 December 2026
- Context: `docs/website-build-prompt-and-vision.md` (v1.1), delivery step 4

Step 4 adds the three public catalogue pages (`/products`, `/products/{category}`,
`/products/{category}/{grade}`) with the gallery, the lightbox, the filter bar and the
spec table. This record covers where the build differs from the spec, or where the spec
leaves a choice open, and why.

## 1. Gallery: native scroll snapping, not Swiper or Embla

The spec names "Swiper 14 or Embla 8" for galleries. `x-gallery` uses neither. The track
is a CSS scroll-snap row, and a small Alpine component (`resources/js/catalogue.js`, about
80 lines) adds the counter, the previous and next buttons, the thumbnail rail and the
arrow keys.

- Swiping is the browser's own, so it is smooth on low-end phones and needs no library.
- A scroll-snap row follows the page direction by itself: in Arabic the next photo is to
  the left, with no RTL mode to configure.
- The arrow keys follow the reading direction too: in Arabic, ArrowLeft is "next".
- The current slide comes from an IntersectionObserver, so the counter is right however
  the row was moved (swipe, trackpad, button, key or thumbnail).
- A grade has a handful of photos; we do not need loop, virtual slides or breakpoints.

Swiper or Embla can come back if a future page needs a carousel with those features.

## 2. Lightbox: PhotoSwipe 5, loaded on first use, in reading order

The lightbox is PhotoSwipe 5, as the spec says. `resources/js/lightbox.js` is a separate
chunk (about 60 KB, 18 KB gzipped, plus its CSS). It is imported the first time someone
opens a photo, so grade pages pay nothing for it until then.

PhotoSwipe lays photos out left to right. Its arrows, arrow keys and swipe are physical.
On Arabic pages it therefore gets the photos in reverse order:

- the next photo sits to the left;
- the left arrow, the ArrowLeft key and a swipe to the right all move forward;
- our own counter (`reading-counter`) shows the reading position, "1 / 2", not
  PhotoSwipe's.

The caption bar holds:

- the grade's name;
- the photo's caption, marked `lang`/`dir` when it is the Arabic fallback;
- the key specs, each value isolated left to right (U+2066 … U+2069) so the Arabic text
  around it cannot reorder it;
- "Request quotation for this", whose link carries the grade and the photo id
  (`/quote?product=…&photo=…`).

The brand colours come from tokens through PhotoSwipe's CSS variables. Its z-index is
`--z-lightbox`.

## 3. Missing English text: show the Arabic, marked as Arabic

Arabic is written first. An English page can exist before the English text does. Every
translatable field is read through `localized()` (`HasTranslationStatus`, and
`Media::localized()` for captions and alt text). It returns a `LocalizedText`:

- the text in the page's language;
- when that is missing, the Arabic text, flagged as a fallback.

`x-localized` puts `lang="ar" dir="rtl"` on any element that shows a fallback, so screen
readers pronounce it correctly and it is laid out right to left inside the English page.

A grade whose English text is incomplete gets:

- a short notice on its page;
- `noindex, follow`, so search engines do not index a half-English page.

Its Arabic page is unaffected.

## 4. Staff see drafts, with a banner and noindex

Anyone who can view the catalogue in the admin (every staff role) can open draft
categories and grades on the public site. Drafts also appear in the category grid. These
pages carry:

- a banner with a link to edit the record;
- `noindex`.

Visitors get a 404. Each edit page has a "View on site" action that opens the public page
in the language being edited. Together these let the owner check a grade before
publishing it.

## 5. Filtering in memory, kept in the address

The filter bar is the Livewire component `CategoryGrades`. A category holds a dozen grades
at most, so it loads them once and filters in memory:

- Within a facet, chips are alternatives (OR). Across facets, they all apply (AND).
- Each chip's count already takes the other facets into account. A chip with no results
  is disabled.
- A facet with fewer than two values is hidden.
- The choice is kept in the query string (`?origin[0]=iran&sort=moq`), so a filtered list
  can be shared or bookmarked. Unknown values in the address are ignored.

## 6. Navigation reads the catalogue

The header mega-menu, the footer and the home page's category tiles used to read a list
in `config/sarh.php`. They now read the published categories from the database:

- `App\Support\CatalogueMenu` caches the categories in every language;
- saving, deleting or restoring a category or grade clears that cache;
- the config list is gone.

The component library page shows the product colours from the `ProductColor` enum.

## 7. Quote links before the quote sheet

The quote sheet is step 5. Until then, every quotation button links to
`/quote?product={id}&photo={media id}`, which still shows the step 1 placeholder page.
Step 5 will open the sheet from these same links, so no catalogue page needs to change.

## 8. The demo grades are drafts outside local development

`DemoCatalogueSeeder` now holds 14 placeholder grades across the three categories, with
33 spec definitions. Categories are published everywhere. Grades are published only when
`APP_ENV=local`, so a seeded staging or production database never shows placeholder
grades to the public. The real list comes from the owner.

## Lesson: an `x-image` inside a positioned box needs a wrapper

`x-image` always sets `position: relative` on its own box. In Tailwind's CSS order
`relative` comes after `absolute`, so a class like `absolute inset-0` passed to it
silently loses. To fill a card, put `x-image` (with `size-full`) inside a span that has
the positioning.
