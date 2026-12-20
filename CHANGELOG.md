# Changelog

All notable changes to this project are recorded here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added

- Delivery step 4: public catalogue pages in Arabic and English.
  - `/products`: the categories as portrait cards with their photo and grade count.
  - `/products/{category}`: a band in the product colour, the grade grid with a filter
    bar, common questions and a closing call to action.
  - `/products/{category}/{grade}`: gallery, key specs, origin, loading ports, minimum
    order, packing, quotation and WhatsApp buttons, downloads, the full spec table,
    packing and loading photos, and other grades of the category.
  - Link previews (Open Graph and Twitter cards) from each record's share image.
- Filter bar (Livewire): chips for standard, packing and origin, with counts, a sort and
  the result count. The choice is kept in the address; the page does not reload.
- `x-gallery`: swipe, previous and next, thumbnails, a "1 / 2" counter and arrow keys,
  all in reading direction.
- Full-screen photos (PhotoSwipe 5, loaded on first use), in reading direction. The
  caption bar shows the grade, its key specs and "Request quotation for this", which
  carries the photo into the quote.
- `x-spec-table`, set like an inspection certificate: grouped rows, test methods, values
  left to right, a "typical" tag and the contract note. On phones the method moves under
  the property, so the table never scrolls sideways.
- Also new: `x-category-card`, `x-grade-card`, `x-key-specs`, `x-packing-options`,
  `x-download-card` (PDF size and language), `x-sticky-quote-bar` (phones; hides while
  scrolling down), `x-cta-band`, `x-preview-banner`, `x-social-meta` and `x-localized`.
- Missing English text falls back to the Arabic, marked `lang="ar" dir="rtl"`. A grade
  without its English text gets a notice and `noindex` on its English page.
- Staff see draft categories and grades on the site, with a banner and `noindex`. The
  admin edit pages have "View on site" in the language being edited.
- Spec sheets and safety data sheets have a document language (Arabic, English or both),
  set in the admin and shown on the download card.
- 14 more spec definitions (viscosities, DSR, emulsion tests, H₂S, carbon, delivery
  temperature), 33 in all.
- ADR 0004 and step 4 screenshots in `docs/screenshots/step-04/`.
- Delivery step 3: catalogue tables for categories, grades, spec definitions, spec
  values, packing types and markets, with translatable Arabic and English fields and soft
  deletes. Grade links are unique within a category.
- Reference data: 19 spec definitions with their ASTM test methods, 6 packing types and
  16 placeholder markets. A placeholder catalogue of three categories and nine grades,
  loaded in local and staging only.
- Spec values render as ranges ("60–70"), minimums ("≥ 100"), maximums ("≤ 0.5"),
  single values or text, with the unit. Up to three are chosen for the product card.
- Photo pipeline: uploads are turned upright and stripped of GPS position and other
  metadata. HEIC is converted to JPEG and the longest edge is limited to 4096 px. Each
  photo gets AVIF, WebP and JPEG renditions at 400, 800, 1600 and 2400 px (never
  upscaled), a blurred placeholder and a 1200 × 630 link-preview crop around its focal
  point. JPEGs get a lossless jpegoptim pass.
- `ResponsiveImage::fromMedia()`, so `x-image` takes catalogue photos.
- Admin catalogue:
  - Categories and grades, edited one language at a time, with translation status
    badges in the lists.
  - Grade forms in tabs: general details, spec values, photos, PDF spec sheet and MSDS,
    and search engines.
  - Photo gallery: drag to reorder; captions and alt text in both languages; shot type;
    a focal point set by clicking the photo; a warning for photos under 2000 px wide.
  - Search-result and WhatsApp link previews that follow the language being edited.
  - Publish and unpublish several records at once.
  - Screens for spec definitions, packing types and markets.
- Admin interface language switch (Arabic by default) in the user menu.
- `catalogue.view` (all staff) and `catalogue.manage` (owner, admin, editor)
  permissions. Sales can read the catalogue but not change it.
- Activity log of catalogue changes (spatie/laravel-activitylog).
- ADR 0003 and step 3 screenshots of the admin.
- Delivery step 2: form components (`x-field`, `x-input`, `x-textarea`, `x-select`,
  `x-phone-input`, `x-number-unit`, `x-checkbox`, `x-radio-tiles`) with labels, hints,
  required and optional markers, and errors announced to screen readers.
- `x-badge`, `x-chip` (filter, pressed state, count, remove), `x-tag`, `x-tooltip`,
  `x-toast` (Livewire and Alpine events, flashed messages), `x-modal` and `x-drawer`
  (native dialog; the drawer becomes a bottom sheet on phones), `x-tabs` (arrow keys follow
  the reading direction), `x-accordion` (one answer open at a time), `x-skeleton`,
  `x-empty-state`, `x-pagination` and `x-breadcrumbs` (with BreadcrumbList JSON-LD).
- `x-image`: AVIF, WebP and JPEG sources, width and height, a blurred placeholder that
  fades out, lazy by default and high priority for the LCP image.
- `php artisan sarh:images` builds responsive image sets and a manifest from
  `resources/images/source/`. Two placeholder images until the photo shoot.
- `resources/js/motion.js`: `data-reveal` (fade-up, fade, clip, words, lines, scale),
  `data-reveal-delay`, `data-parallax` and `data-count-to`, all off under reduced motion.
- Smooth scrolling with Lenis on desktop, loaded on demand.
- Page transitions with `wire:navigate`: links prefetch on hover and a navy curtain with
  the logo mark covers the change.
- Floating WhatsApp button on public pages, prefilled with the current page.
- Library sections for every new component in both themes, and ADR 0002.
- Delivery step 1: Laravel 13 application with MariaDB, Redis sessions, cache and queue.
- Arabic (default, RTL) and English (LTR) routes under `/ar` and `/en`, with a language
  switch that keeps the current page, `hreflang` alternates and canonical URLs.
- Placeholder pages for every phase 1 route in the site map.
- Brand tokens (`resources/css/tokens.css`) mapped to Tailwind 4 utilities, light, dark
  and per-product themes, and `App\Support\BrandTokens` for PHP.
- Self-hosted Noto Kufi Arabic and IBM Plex Sans Arabic with per-locale preloads.
- Brand logos, favicons and app icons from the brand kit; an inline icon sprite.
- Base layout, header (transparent over the hero, solid after scrolling, products
  mega-menu, full-screen mobile menu) and footer.
- Components: container, section, stack, grid, eyebrow, heading, button, icon, logo,
  language switch, page header and brand motifs (horizon rule, horizon arcs, rivers,
  base band, landscape, mark).
- Staff-only component library at `/{locale}/_components`.
- Filament admin at `/admin` with brand colours and fonts, staff roles (owner, admin,
  sales, editor) and two-factor sign-in required for owner and admin.
- `php artisan sarh:staff` to create staff accounts.
- Pest feature, architecture and Playwright browser tests; Pint and Larastan level 6.
- GitHub Actions workflow running lint, static analysis, tests and an asset build on
  every pull request.

### Changed

- The header mega-menu, footer and home page list the published categories from the
  database (cached, cleared when the catalogue changes), linking to each category page.
  The divisions list in `config/sarh.php` is removed.
- The placeholder catalogue now has 14 grades in three categories. Outside local
  development the grades are seeded as drafts, so they never go live by accident.
- Numbers and their units (25 °C, 99 %) no longer break across lines in spec labels.
- Tests run on the MariaDB test database instead of SQLite. CI starts a MariaDB 10.11
  service and installs imagick and jpegoptim.
- Every test uses a fake `media` disk, so uploads never touch development photos.
