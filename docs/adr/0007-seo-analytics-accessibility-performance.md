# ADR 0007: Search, analytics, accessibility and performance

- Status: accepted
- Date: 20 December 2026
- Context: `docs/website-build-prompt-and-vision.md` (v1.1), delivery step 7

Step 7 makes the site findable, measurable, usable by everyone and fast on a mid-range
phone. This record covers where the build differs from the spec, or where the spec leaves
a choice open, and why.

## 1. Search engines

- **Every page carries its own metadata from the layout**: title, description, canonical
  (the address without its query, so filters and campaign tags do not make duplicates),
  `hreflang` for Arabic, English and `x-default` (Arabic), Open Graph and Twitter cards.
  A page without a photo of its own shares a branded card, `public/images/og/default-{ar,en}.png`,
  drawn from the brand kit's reverse logo by `npm run share-image`.
- **A grade not yet translated into English** has no English `hreflang` and no entry in
  the English sitemap: its English page shows the Arabic text and is marked `noindex`
  (step 4), so pointing search engines at it would only be undone.
- **JSON-LD** (`App\Support\StructuredData`): `Organization` with the legal names in both
  languages and the logo on every page; `Product` for each grade, with the company as
  brand, the category, the photos, the standard and every spec as a `PropertyValue`
  (minimum and maximum kept as numbers, the test method as `measurementTechnique`);
  `BreadcrumbList` wherever breadcrumbs show; `LocalBusiness` with the office position on
  the page that has the contact block. No `offers`: there are no public prices (quotations
  only), and an offer without a price is invalid. The JSON is encoded so that text in a
  field can never close the script tag.
- **Sitemaps** are built on request, one per language with an index at `/sitemap.xml`.
  Each entry lists its other language, and `lastmod` is the content's last change.
- **`robots.txt` and a site-wide `noindex` follow one setting, `SARH_INDEXABLE`.** Unset
  or empty, it is on when `APP_ENV=production` and off everywhere else, so a production
  `.env` copied from `.env.example` needs nothing. A staging server that runs as
  production sets it to `false`. The admin and the component library are disallowed.

## 2. Analytics without cookies

The spec names Plausible or Umami, self-hosted. Both are supported. `SARH_ANALYTICS_PROVIDER`
picks one, and `SARH_ANALYTICS_SCRIPT` with `SARH_ANALYTICS_SITE_ID` turns it on (PLACEHOLDER:
off while empty). Neither sets cookies, so no consent banner is needed. The script is
never loaded in the admin.

Elements carry `data-track="<event>"` and optional `data-track-<name>` props;
`resources/js/analytics.js` sends a click on them to whichever tool is loaded:
`quote_open`, `whatsapp_open` (with `from: quote` when it comes from the form),
`spec_download` (with the document type) and `lang_switch` (with the target language).
`quote_submit` comes from the form's `quote-sent` event, with the grade, the form
(sheet or page) and whether WhatsApp opened. That event used to carry the visitor's name,
phone and email for no listener at all; window events are readable by any script on the
page, so now it carries what was asked for, never who asked. Every event is also
dispatched on the document as `sarh:track`, which the browser tests read.

## 3. Accessibility (WCAG 2.2 AA)

An axe-core audit of every kind of page, in both languages, on desktop and phone, and of
the open menu, quote sheet and lightbox, found and fixed:

- the showcase spec labels at 70% opacity (3.4:1 on the teal panel): full ink now;
- breadcrumbs on the coloured category band used the light-theme grey (2.4:1): they take
  the band's colour (`inverse`);
- category cards: light text over a photo whose scrim faded to 35% under the title. The
  scrim is now 65% or more under all the text, and the card's base is navy, not the
  product colour, so the text stays readable if the photo has not loaded (sulfur yellow
  under sand text was 1.5:1);
- the lightbox dialog had no name; the quote form skipped a heading level on `/quote`;
  the WhatsApp button sat outside any landmark (now its own `aside`).

Touch targets are 44 × 44 px: small buttons grow from 40 to 44 px, the grade card's quote
button too; breadcrumbs, the category link on a grade, the showcase link and the legal
links are 44 px tall everywhere; the footer's link lists get 44 px rows on screens under
1024 px and on touch screens. On a desktop with a mouse they keep their compact rhythm,
which still meets WCAG 2.5.8 (24 px) by spacing.

**The map pins are no longer buttons.** Fifteen 24 px pins, some overlapping (Qatar and
Bahrain), each a tab stop announcing a country name that the list under the map already
gives. They are now a mouse-over hint, hidden from assistive technology. The map keeps
its text alternative and the list.

**Alt text is required in the admin**, in both languages, when photos are uploaded (one
description for the batch, to refine per photo) and when one is edited. Older photos
without it show a warning badge in the gallery.

Already in place from earlier steps and now covered by tests: the skip link, the 3 px
amber focus ring, focus kept inside and returned from the menu, sheet and lightbox,
`aria-live` form errors, the hero film hidden from assistive technology (silent, no
speech to caption), and `lang`/`dir` on mixed-language text.

## 4. Performance

Lighthouse 12, mobile with its default simulated throttling (slow 4G, 4× CPU), against a
production-like server (debug off, brotli, page cache on) with the demo catalogue:

| Page | Performance | Accessibility | Best practices | SEO | LCP | TBT | CLS |
|---|---|---|---|---|---|---|---|
| Home, Arabic | 96 | 100 | 100 | 100 | 2.7 s | 50 ms | 0.001 |
| Home, English | 98 | 100 | 100 | 100 | 2.4 s | 40 ms | 0 |
| Category (bitumen), Arabic | 96 | 100 | 100 | 100 | 2.6 s | 30 ms | 0 |
| Category (sulfur), English | 98 | 100 | 100 | 100 | 2.4 s | 20 ms | 0 |
| Grade (bitumen 60/70), Arabic | 97 | 100 | 100 | 100 | 2.6 s | 10 ms | 0 |
| Grade (granular sulfur), English | 98 | 100 | 100 | 100 | 2.3 s | 20 ms | 0 |

Before this step: Home 71, Category 89, Grade 87; SEO 69 (blocked from indexing), total
blocking time up to 930 ms. What changed, by effect:

- **Sections from the third on use `content-visibility: auto`**: the browser lays out and
  paints a long page one screen at a time. Total blocking time went from 930 ms to 60 ms
  on the home page. Full-page screenshots render all sections first (`scrollThrough()`).
- **The hero is animated by CSS (`data-intro`)**, with its words split on the server,
  instead of waiting for the script bundle to reveal them: the largest text on the page
  was painted 2.2 s late.
- **The script bundle loads with `fetchpriority="low"`** and the duplicate preload tags
  are gone: the stylesheet, fonts and first image get the bandwidth first. Nothing on the
  first screen needs the script.
- **Five font files instead of nine, and the Arabic ones trimmed.** Plex Arabic 400 and
  600, Plex Latin 400 and 600, and Kufi 800. Medium (500) text is drawn with 400, Plex
  bold with 600 and Kufi sub-headings (700) with 800; `font-synthesis-weight: none`
  keeps the browser from faking weights. `scripts/subset-fonts.sh` trims the Arabic files
  to the Arabic block with every OpenType feature and the hinting kept: 135 KB down to
  78 KB, and every Arabic string of the site renders pixel for pixel as with the
  originals (checked before committing). The two preloads per language are unchanged.
- **Builds are reproducible**: Tailwind no longer scans `storage/framework/views`, where
  the compiled admin views made the public stylesheet differ from one machine to another.

Budgets on first load: JavaScript 101 KB gzip (budget 150), CSS 16 KB gzip (budget 50),
fonts 2 preloaded files per language.

**Arabic pages reach LCP 2.6–2.7 s in the lab**, against 2.3–2.4 s in English and the
spec's 2.5 s. An Arabic page needs Arabic and Latin faces (digits, grade codes and
Latin eyebrows are Latin), so it downloads about 70 KB more fonts than an English page
before its largest element settles. Preloading them all would break the two-preload rule;
merging Latin into the Arabic files would make English pages heavier. The lab figure
assumes a slow 4G phone; the spec's thresholds are field targets at the 75th
percentile, to confirm with real visitors (the analytics tool reports Web Vitals) once
the site is live. Real photos are heavier than the demo placeholders, so run Lighthouse
again on staging with them.

### Full-page cache

`spatie/laravel-responsecache` stores public pages for guests (`App\Http\Cache\GuestPageProfile`):

- only GET pages answered 200; never for signed-in staff (drafts and previews), and
  never for a page that shows a one-time message (a flashed toast or form errors);
- each visitor gets their own CSRF token back in the stored page;
- campaign tags (`utm_*`, `gclid`, `fbclid`) do not make a separate page. `CaptureUtm`
  runs before the cache, so the tags are still kept for the quotation. The language
  switch no longer copies them into its link, where one visitor's campaign would have
  followed another;
- **emptied whenever content changes**: any save or delete of a page, block, grade,
  category, spec, packing type, market or photo (`ClearsResponseCache`), and any change to
  the company or sales settings. A deploy runs `php artisan responsecache:clear`
  (translations and views are not models);
- **a cache store of its own** (`responses`, files under `storage/framework/cache/responses`):
  the package empties its whole store when it clears, which would otherwise reset the
  quotation rate limits and every other cached value.

Like `SARH_INDEXABLE`, `RESPONSE_CACHE_ENABLED` unset or empty means on in production
only, so a production `.env` copied from `.env.example` caches and a developer sees a
changed view at once. Tests run with it off, except the tests of the cache itself.

## Consequences

- Staging sets `SARH_INDEXABLE=false` if it runs with `APP_ENV=production`; production
  needs nothing (step 8's staging config and checklist include it).
- The analytics tool, if it is hosted on its own domain, must be allowed by the content
  security policy in step 8 (script and connect sources).
- A new model whose content shows on public pages must use `ClearsResponseCache`.
- A new font weight costs a file per script (Arabic and Latin): add one only with a
  reason, and run `scripts/subset-fonts.sh` on a new Arabic file.
- A section that must render before it is scrolled to (for example, one measured by
  script while off-screen) opts out with `content-visibility: visible`.
