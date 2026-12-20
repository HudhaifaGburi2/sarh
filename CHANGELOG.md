# Changelog

All notable changes to this project are recorded here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added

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
