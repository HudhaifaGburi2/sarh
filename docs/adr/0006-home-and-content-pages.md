# ADR 0006: Home and content pages built from blocks, and the markets map

- Status: accepted
- Date: 20 December 2026
- Context: `docs/website-build-prompt-and-vision.md` (v1.1), delivery step 6

Step 6 builds the home page's cinematic sections, the content pages (About, Quality,
Logistics, Markets, Contact, Privacy, Terms) and the markets map, all editable in the
admin. This record covers where the build differs from the spec, or where the spec leaves
a choice open, and why.

## 1. Every page is a list of blocks, the home page included

Two tables: `pages` (slug, title, summary, SEO fields, published) and `page_blocks`
(page, type, JSON data, visible, sort). A block's type is `App\Enums\BlockType`: hero,
statement, product showcase, featured grades, numbered list, figures, photo and text,
markets map, partner logos, gallery, questions, text, contact details and the quotation
call to action. Each type has one Blade view in `resources/views/blocks/`.

- **The home page is a page like the others**, so staff can change its opening photo and
  film, reorder its sections or hide one without a deploy.
- **The site map is fixed.** `Page::ROUTES` maps the eight slugs to their named routes.
  Staff edit pages but cannot add or delete one in phase 1: a new page needs a route, a
  menu entry and a design decision, not a form.
- **Text in a block is `{ar, en}` per field**, not a spatie/translatable attribute, because
  it sits inside JSON lists (the points of a numbered list, the questions of an FAQ).
  `App\Pages\BlockData` reads it with the same Arabic fallback as the catalogue: English
  pages show the Arabic where the English is missing, marked `lang="ar" dir="rtl"`. A
  page's translation status combines its title with every visible block.
- **Rich text is Markdown**, rendered with raw HTML stripped and unsafe links dropped
  (`Str::markdown` with `html_input: strip`, `allow_unsafe_links: false`). Staff get
  headings, lists and links, and nothing that can break the page or the brand.
- **Sections that follow one of the same background share one gap.** `x-section` marks
  its theme in `data-section`, and an unlayered rule in `app.css` drops the second top
  padding, so pages built in any order keep an even rhythm.

## 2. The editor: one Builder field, Arabic and English side by side

The page form (Content › Pages) has four tabs: General (title, summary, published, the
opening film), Content (the blocks), Photos and SEO.

- **The blocks are one Filament Builder.** `EditPage` loads the `page_blocks` rows into it
  and, on save, writes them back in the order shown inside one transaction. Hidden blocks
  stay in the list, collapsed and labelled "hidden".
- **Every text field comes as a pair**, Arabic then English, side by side, with the
  Arabic required where the field is. One screen shows whether a block is translated,
  which the locale switcher on the grade form cannot.
- **Block photos are chosen from the page's own photos.** The Photos tab reuses the grade
  gallery manager (bulk upload, captions and alt text in both languages, focal point);
  the shot type is shown for grades only. A block stores the photo's id.

## 3. The hero film plays only on fast connections

The home hero shows its photo, drifting from 1.0 to 1.06 over 12 seconds, under a flat
navy scrim (the brand has no gradients). The film, if one is uploaded, loads only when:

- motion is allowed (no `prefers-reduced-motion`), and
- the Network Information API reports 4G and no Save-Data, or, where the browser has no
  such API (Safari, Firefox), the screen is at least 1024 px wide.

The `<video>` has `preload="none"` and no `<source>` until then. The photo is its poster,
and the film fades in once it plays. It pauses when scrolled out of view.

## 4. The product showcase pins with CSS, not GSAP

ADR 0002 planned GSAP ScrollTrigger, loaded on demand, for the pinned showcase. It is
built without it:

- **The stage is `position: sticky`**, inside a track one screen tall per category.
  Invisible steps, one per screen, sit in the track; an IntersectionObserver with a
  zero-height band across the middle of the screen (`rootMargin: -50% 0px -50% 0px`)
  makes the step crossing it active, and the panels cross-fade.
- **Why:** the panels switch, they do not scrub, so the observer is all the logic the
  effect needs. It costs a few hundred bytes instead of about 45 KB (gzipped) of GSAP
  and ScrollTrigger, and works with Lenis without a scroller proxy.
- **Fallback:** on phones, with reduced motion or without JavaScript the panels stack,
  each a full-width band in its category colour.

The facts on each panel come from the catalogue (number of grades, standards, loading
ports), so the showcase never says more than the grades behind it.

## 5. The markets map is an SVG drawn on the server from Natural Earth

- **Built once, at build time.** `npm run map` (`scripts/build-map.mjs`) reads Natural
  Earth 1:50m country shapes (`world-atlas`, public domain), simplifies them with
  `topojson-simplify`, projects them (Mercator) and writes the paths to
  `resources/data/maps/region.json` (20°–125° E, 12° S–46° N, 26 KB) and `iraq.json`
  (2.6 KB, for the office map). These are dev dependencies only.
- **Projected on the server.** `App\Support\MapProjection` places markets and the
  loading port with the same projection and draws each route as a curve bowed north.
  The SVG is in the HTML: no map library, no tiles, no third-party requests, and it is
  its own static fallback.
- **The routes draw themselves** from the loading port in southern Iraq (the amber dot)
  when the map comes into view, one after another. Each route has `pathLength="1"` and no
  `vector-effect`: with `non-scaling-stroke`, Chrome measures the dash on screen and cut
  the routes short. On phones the stroke is doubled instead.
- **Every market is a focusable pin with its name**, and the markets are also listed
  under the map, for screen readers and for small screens where the pins crowd.
- **Small markets show only their dot.** At this scale Bahrain and similar countries
  simplify away; the pin and the list still show them. Markets outside the map's
  bounds are not drawn on it but stay in the list.

## 6. The office map is a picture, not an embed

The contact block shows Iraq with the office as an amber dot, linking to Google Maps
(the link set in the admin, or a search at the coordinates). An embedded Google map
would load hundreds of kilobytes of script and set third-party cookies before anyone
asked for it.

## 7. Company details live in Settings › Company

`App\Settings\SiteSettings` holds the office address and hours, its coordinates and map
link, the office phone, the commercial registration number, the social profiles, the
figures of the stat row and the inspection partners. The settings migration seeds them
from `config('sarh.*')`; the footer and the contact block read them.

- **The figures and the partners start empty, and their blocks stay hidden until set.**
  The spec asks for real figures and named partners only; the site does not invent
  either.
- spatie/laravel-settings casts properties from their `@var` docblock and cannot parse
  array shapes. `stats` and `partners` describe their shape with `@phpstan-var`, which it
  ignores and Larastan reads.

## 8. Content is a placeholder draft

`PagesSeeder` (run by a migration, so every environment has the pages) writes the first
draft of every page in Arabic and English. All of it is marked PLACEHOLDER: the company
story, the inspection steps, the delivery terms and the questions need the owner's
review, and the privacy policy and terms need a lawyer's.
