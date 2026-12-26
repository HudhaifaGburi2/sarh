# Sarh Al-Ofuq Website: Build Prompt and Vision Plan

**صرح الأفق · نحو أفقٍ أرحب · Toward a wider horizon**

Version 1.1 · 20 December 2026 · Laravel 13 application on MariaDB, self-hosted on Contabo VPS

> **Changes in 1.1 (20 December 2026).** Corrected to match the real project. MariaDB 10.11 LTS replaces MySQL 8.4 (owner's decision). Brand kit paths now point at `sarh-alofuq-brand-kit/`: there is no `brand/` folder and no web kit zip. Package versions were checked on Packagist and npm: Livewire 4, not 3, because Filament 5 requires it; Pest 5 with its Playwright browser plugin instead of Dusk; Swiper 14; Vite 8; Node 24 LTS. New section C6 records the verified development environment.

This file has three parts:

- **Part A: Vision plan.** What we are building, why, and in what order (phases 0 to 5).
- **Part B: The build prompt.** One block to paste into Claude Code, Cursor or any AI coding agent. It is self-contained: design tokens, components, data model, routes, flows, admin, deployment, and acceptance criteria.
- **Part C: Reference.** Server runbook for Contabo, security checklist, performance budget, content and photo brief, open decisions.

---

# PART A · VISION PLAN

## A1. What the website is

The website is our **showroom, gallery and office**. A buyer in Amman, Dubai or Mumbai should feel the same thing they feel walking into a serious company's office: calm, confident, precise. It does three jobs:

1. **Impress.** A cinematic first impression, like a premium car maker's landing page: full-screen imagery, slow motion, large type, lots of air. Our "cars" are our products: bitumen, sulfur and energy products, shown as beautifully as a luxury object.
2. **Inform.** Each product has a gallery of grades. Each grade has high-quality images, a spec table, packing options, origin, loading port and a downloadable spec sheet. Specifications over adjectives.
3. **Convert.** From any grade or image, one tap on "Request quotation / اطلب عرض سعر" opens our **WhatsApp Business** chat with a prefilled message: product, grade, specs, quantity, packing, destination, image link and page link. Every request is also saved in our database first, so nothing is lost and it becomes the start of an offer.

Later the same app grows into a **client portal**: accounts, quotation history, offers and contracts with our SO reference numbers, and shipment tracking.

## A2. Experience principles

| Principle | What it means in practice |
| --- | --- |
| Cinematic, not busy | One idea per screen. Full-bleed media, slow reveals (600–900 ms, ease-out), no carousels that auto-race, no confetti. |
| Product as hero | Every product and grade is photographed and presented like a luxury object: dark ground, warm light, macro texture of bitumen and sulfur crystals. |
| Arabic first, English equal | RTL default at `/ar`, full English at `/en`. Not a translation in small print. Codes, grades, numbers stay Latin digits and LTR. |
| Two taps to WhatsApp | From home: Product card → Grade → "Request quotation". The quote sheet slides up, prefilled. One more tap opens WhatsApp. |
| Specs build trust | ASTM/EN standards, test values, SGS/Intertek inspection, packing photos. Precise numbers beat marketing words. |
| Fast in Iraq | Many buyers are on mobile data. Lighthouse 90+ mobile, images in AVIF/WebP, video only on fast connections. |
| Brand discipline | Only the brand palette. One amber accent per screen. No gradients, no drop shadows, no stock oil rigs behind text (brand rule). |

## A3. Inspiration, without copying

The reference is the *feel* of premium automotive landing pages: a full-screen hero with a slow film, a sticky minimal header that turns solid on scroll, model "cards" that open into a configurator-like detail, and a strong single call to action. We do **not** use any Mercedes-Benz name, star, typeface, layout copy or imagery. Our language comes from our own mark: horizon arcs, the sunrise dot, converging rivers, the navy base band.

## A4. Site map

```
/{locale}                      Home (cinematic landing)
/{locale}/products             All product categories
/{locale}/products/{category}  Category gallery: grades grid (e.g. /ar/products/bitumen)
/{locale}/products/{category}/{grade}   Grade detail: gallery, specs, quote
/{locale}/quote                Quote request (also opens as a sheet from any grade)
/{locale}/quote/thanks/{ref}   Confirmation + "open WhatsApp" fallback
/{locale}/about                Company, story of the mark, values
/{locale}/quality              Standards, inspection, labs, certificates
/{locale}/logistics            Ports, Incoterms, packing, routes map
/{locale}/markets              Markets we serve (map)
/{locale}/contact              Office, WhatsApp, email, map
/{locale}/legal/privacy, /terms
/admin                         Filament admin panel (staff only)
/{locale}/account/...          Phase 3: client portal
```

## A5. Phased roadmap

| Phase | Name | Scope | Outcome |
| --- | --- | --- | --- |
| **0** | Foundations (1 week) | Domain, Contabo server hardening, Laravel 13 skeleton, CI/CD, tokens + component library page, photo shoot brief | A styled empty app deployed at staging.domain with HTTPS |
| **1** | Showroom MVP (3–4 weeks) | Home, products, category galleries, grade detail, quote sheet → DB + WhatsApp, about/quality/logistics/contact, AR/EN, SEO, admin for products/grades/media/quotes/settings | Public launch. Every quote is stored and lands in WhatsApp |
| **2** | Sales desk (2–3 weeks) | Admin quote pipeline (New → Contacted → Offer sent → Won/Lost), assign to staff, notes, convert a quote into an **Offer** with an SO number (`SO-YYYYMMDD-CCC-NNNNNN-O`), branded PDF offer from the brand template, email/WhatsApp share link | The website becomes the deal register; replaces the Excel register |
| **3** | Client portal (3–4 weeks) | Client accounts (email + OTP or password, optional WhatsApp OTP later), company profile, saved addresses/ports, my quotations, my offers (view, accept online with name + timestamp), re-order | Repeat buyers self-serve |
| **4** | Contracts & orders (4–6 weeks) | Offer → Contract (`-C`, same serial), Proforma (`-P`), Invoice (`-I`), Amendments (`-A`), revisions (`-R1`). Order record with shipments: loading port, vessel/truck, B/L, inspection certificate, documents vault, status timeline, notifications | Clients track orders from offer to delivery |
| **5** | Scale | Price indications board (optional, staff-controlled), WhatsApp Cloud API two-way integration, CRM analytics, more product divisions (sub-brands), more languages (Turkish, Hindi), mobile app wrapper (PWA) | Wider horizon |

## A6. Success measures

- Quote requests per week, and share from mobile.
- Time from quote request to first WhatsApp reply (target under 1 business hour).
- Quote → offer → contract conversion.
- Lighthouse mobile ≥ 90 for performance, accessibility, best practices, SEO.
- Zero lost requests: every WhatsApp click has a DB record.

---

# PART B · THE BUILD PROMPT

Copy everything inside the block below into your AI coding agent, run from the repository root. The brand kit is the folder `sarh-alofuq-brand-kit/` at the repository root. It holds the real logos, fonts and tokens; see BRAND KIT FILES inside the prompt. There is no separate web kit zip.

````markdown
# ROLE
You are a senior Laravel architect and a senior product designer with experience building
premium, cinematic brand websites (automotive / luxury level of polish) and B2B commerce
systems. You write production-grade, tested, secure code. You ship in small, reviewable
commits and keep a CHANGELOG.

# PROJECT
Build the website and admin for **Sarh Al-Ofuq General Trading, Import & Export LLC**
(شركة صرح الأفق للتجارة العامة والاستيراد والتصدير محدودة المسؤولية), Baghdad, Iraq.
We trade bitumen, sulfur and other petroleum/energy products to buyers in Iraq, Jordan,
the Gulf, Turkey and Asia.

The site is our showroom and office. It must feel cinematic and premium, like a luxury car
maker's landing page (full-screen media, slow reveals, large confident type, generous space),
but uses ONLY our own brand. Do not use any other company's name, logo, fonts, copy or images.

Primary goal: a buyer finds a product grade, sees beautiful images and exact specs, and in
two taps sends us a quotation request on WhatsApp Business, prefilled with product, grade,
specs, quantity, packing, destination, image link and page link. Every request is also saved
in our database.

This is phase 1 of a long-term platform (client accounts, quotation history, offers and
contracts with our SO numbering, order tracking). Architect for that from day one.

# STACK (use exactly this unless a step is impossible; explain any change)
Versions were checked on Packagist and npm on 20 December 2026; take the latest minor when
you start.
- PHP 8.4 (required: Pest 5 and several Spatie packages need ^8.4), Laravel 13 (13.48),
  Composer 2 (2.11).
- Frontend: Blade + Livewire 4 (4.4; Filament 5 requires ^4.4.9) + Alpine.js (bundled with
  Livewire), Tailwind CSS v4 (4.3) mapped to our CSS custom properties (tokens below are the
  single source of truth; Tailwind theme reads them). Vite 8 + laravel-vite-plugin 3 for
  assets. No SPA framework.
- Motion: GSAP 3 (3.15) + ScrollTrigger (free licence) for scroll reveals and the hero; Lenis
  (1.3) for smooth scroll (disabled when prefers-reduced-motion). Swiper 14 or Embla 8 for
  galleries, PhotoSwipe 5 for full-screen zoom/lightbox.
- Admin: Filament 5 (5.12, panel at /admin) with filament/spatie-laravel-media-library-plugin,
  filament/spatie-laravel-settings-plugin and lara-zeus/spatie-translatable (Filament's own
  translatable plugin stopped at v3).
- Media: spatie/laravel-medialibrary with responsive images + conversions (AVIF, WebP, JPEG
  fallback), spatie/image-optimizer. Store originals on local disk `media` (S3-compatible
  driver ready for later: Contabo Object Storage).
- i18n: mcamara/laravel-localization (URL prefix /ar default, /en) + spatie/laravel-translatable
  for model fields (JSON columns).
- SEO: spatie/laravel-sitemap, artesaos/seotools (or hand-written meta component), JSON-LD.
- Auth/roles: Laravel built-in auth for staff, spatie/laravel-permission (roles: owner,
  admin, sales, editor). Phase 3 clients use a separate `client` guard.
- Queues/cache/sessions: Redis. Queue worker under Supervisor. Laravel Horizon.
- PDF (phase 2): spatie/laravel-pdf with Browsershot (Chromium) so offers render with our
  HTML brand templates and real fonts.
- Database: MariaDB 10.11 LTS (utf8mb4, utf8mb4_unicode_ci) with Laravel's `mariadb`
  driver; the same version ships with Debian 12 and Ubuntu 24.04. *(As built: MariaDB
  12.3 in production and CI, chosen in step 8; local 10.11 still works. ADR 0008 §6.)* Keep queries DB-agnostic
  (Pest runs on in-memory SQLite; PostgreSQL 16+ should also work). In MariaDB a `json`
  column is LONGTEXT with a JSON_VALID check: use Eloquent JSON casts and
  `whereJsonContains`, not MySQL-only JSON features.
- Testing: Pest 5 (PHPUnit 13) + pest-plugin-laravel, pestphp/pest-plugin-browser
  (Playwright) for the 3 smoke flows, Larastan 3 at level 6, Pint.
- Monitoring: Sentry (laravel) or Flare, plus spatie/laravel-health and spatie/laravel-backup.
- Forms and spam: propaganistas/laravel-phone (E.164 validation),
  ryangjchandler/laravel-cloudflare-turnstile, spatie/laravel-honeypot, mews/purifier for
  rich text.
- Deploy: Deployer 8. *(Built: a Docker image deployed by Coolify behind Cloudflare; see
  ADR 0008 and `docs/RUNBOOK.md`.)*

# BRAND KIT FILES (in the repo at `sarh-alofuq-brand-kit/`)
- `BRAND-GUIDELINES.md` is the brand book (idea, logo rules, colour, type, graphic language,
  voice). `NUMBERING-GUIDE.md` has the SO reference rules. If they disagree with this
  prompt, they win.
- `logos/svg/`: 21 outlined SVGs (no fonts needed): `horizontal-ar`, `horizontal-en`,
  `stacked` and `mark`, each in `color`, `reverse`, `mono-navy`, `mono-black` and
  `mono-white`, plus `app-icon`. `logos/png/` has the same set at 2400px.
  `templates/logos/` adds `_horizontal-ar-reverse-transparent.svg` and
  `_stacked-reverse-transparent.svg`: reverse lockups without the navy ground, for the
  transparent header over the hero and for photos.
- `templates/fonts/`: the 11 web WOFF2 files. `templates/brand.css`: their `@font-face`
  rules and the base tokens. `fonts/`: desktop TTFs and `OFL.txt` (ship OFL.txt with the
  web fonts).
- `templates/website.html`: the approved static home mock (RTL, navy hero with the
  landscape, product cards keyed to product colours). Start the hero and product cards
  from it. The other templates (letterhead, quotation, contract, business card, social)
  are the HTML masters for the phase 2 branded PDFs.
- Copy what the app needs into `resources/` (fonts, logos). Do not edit the kit itself.
- Placeholders still open in the kit: domain `sarhalofuq.com` (unconfirmed), phone
  `+964 7XX…`, email, commercial registration number.

# BRAND RULES (non-negotiable)
- Arabic is the default language and RTL. English is a full equal version (LTR).
- Codes, grades, numbers, phone numbers stay in Latin digits and are wrapped in
  `<span dir="ltr">` / `.ltr` so they render correctly in Arabic text.
- Palette weighting: ~60% navy or white, 25% sand, 10% teal, 5% amber.
  ONE amber accent per screen (usually the primary CTA).
- Arabic headlines: Noto Kufi Arabic 700/800. Everything else: IBM Plex Sans Arabic 400–700.
  English headlines: Plex SemiBold, never Kufi.
- No gradients on UI surfaces, no drop shadows on text, no stock oil-rig photos behind text.
  A dark scrim (navy at 40–65% opacity) behind text on photos is allowed and required.
- Graphic language comes only from our mark: horizon arcs (max 3, thin), the horizon rule
  with the amber sunrise dot, converging teal rivers, the navy base band ending teal with an
  amber step.
- Logos: horizontal Arabic-first in the header (reverse on navy, colour on light; the
  transparent reverse file over the hero), English-first lockup on /en, mark only for
  favicon/app icon. Min width 160px; clear space = 3 × the horizon bar height. Never
  stretch, recolour or redraw.
- Voice: confident, precise, short sentences. "Bitumen 60/70 — ASTM D946, inspected by SGS"
  beats "premium quality bitumen".

# DESIGN TOKENS
Create `resources/css/tokens.css`. Every component reads tokens; no raw hex in components.

```css
:root {
  /* ---- Brand palette ---- */
  --navy-950:#0A2030; --navy-900:#0E2A3B; --navy-800:#143547; --navy-700:#1B4258;
  --navy-500:#3D6478; --navy-300:#8FA9B6; --navy-100:#DCE5EA;
  --teal-700:#185A61; --teal-600:#1F6F78; --teal-400:#3F959C; --teal-300:#5FB3B8; --teal-100:#DDEFF0;
  --amber-700:#9A5E0E; --amber-600:#C07F1E; --amber-500:#D9932B; --amber-400:#E6A445; --amber-100:#F8E7CC;
  --sand-50:#F6F1E8; --sand-100:#F0E8DA; --sand-200:#E9DFCD; --sand-300:#D8CFBF;
  --stone-700:#3F464B; --stone-500:#5E666C; --stone-300:#A3A9AD;
  --white:#FFFFFF;
  /* product colours: only on their own product */
  --sulfur-400:#E8C547; --sulfur-100:#FBF3D3;
  --bitumen-950:#15171A; --bitumen-800:#24272B;
  --energy-600:#1F6F78;           /* "other energy products" uses teal */

  /* ---- Semantic roles (light) ---- */
  --bg:var(--sand-50); --bg-alt:var(--white); --surface:var(--white); --surface-alt:var(--sand-100);
  --surface-inverse:var(--navy-900); --surface-deep:var(--navy-950);
  --ink:var(--navy-900); --ink-muted:var(--stone-500); --ink-subtle:var(--stone-300);
  --ink-inverse:var(--sand-50); --ink-inverse-muted:#C9D6DC;
  --border:var(--sand-300); --border-strong:var(--navy-900); --border-inverse:var(--navy-700);
  --accent:var(--amber-500); --accent-hover:var(--amber-400); --accent-ink:var(--amber-700);
  --link:var(--teal-600); --link-inverse:var(--teal-300);
  --focus:var(--amber-500);
  --success:#2F7D4F; --warning:var(--amber-600); --danger:#B3402E; --info:var(--teal-600);
  --whatsapp:#25D366;   /* only on the WhatsApp icon, never as a large surface */
  --scrim:rgba(10,32,48,.55); --scrim-strong:rgba(10,32,48,.72);

  /* ---- Typography ---- */
  --font-display:"Noto Kufi Arabic","IBM Plex Sans Arabic",system-ui,sans-serif;
  --font-body:"IBM Plex Sans Arabic",system-ui,sans-serif;
  --font-display-en:"IBM Plex Sans Arabic",system-ui,sans-serif; /* SemiBold for EN heads */
  --fs-2xs:.75rem; --fs-xs:.8125rem; --fs-sm:.9375rem; --fs-md:1.0625rem; --fs-lg:1.25rem;
  --fs-xl:1.5rem;
  --fs-h4:clamp(1.25rem,1.6vw,1.5rem);
  --fs-h3:clamp(1.5rem,2.2vw,2rem);
  --fs-h2:clamp(1.875rem,3.6vw,3rem);
  --fs-h1:clamp(2.5rem,6vw,5rem);
  --fs-display:clamp(3rem,9vw,8rem);       /* hero only */
  --fw-regular:400; --fw-medium:500; --fw-semibold:600; --fw-bold:700; --fw-black:800;
  --lh-tight:1.25; --lh-heading:1.45; --lh-body:1.9;
  --tracking-eyebrow:.2em; --tracking-en-display:-.01em;

  /* ---- Space (4px base) ---- */
  --s-0:0; --s-1:4px; --s-2:8px; --s-3:12px; --s-4:16px; --s-5:24px; --s-6:32px;
  --s-7:48px; --s-8:64px; --s-9:96px; --s-10:128px; --s-11:192px;
  --section-y:clamp(64px,10vw,160px);
  --gutter:clamp(20px,4vw,48px);

  /* ---- Layout ---- */
  --container:1280px; --container-wide:1520px; --container-text:720px;
  --nav-h:76px; --nav-h-compact:60px;
  --bp-sm:640px; --bp-md:860px; --bp-lg:1100px; --bp-xl:1440px; /* reference only */

  /* ---- Shape & depth ---- */
  --radius-xs:2px; --radius-sm:4px; --radius-md:8px; --radius-lg:16px; --radius-xl:24px; --radius-pill:999px;
  --border-w:1px; --border-w-strong:2px;
  --shadow-1:0 1px 2px rgba(14,42,59,.06),0 4px 16px rgba(14,42,59,.06);
  --shadow-2:0 8px 32px rgba(14,42,59,.12);
  --shadow-3:0 24px 64px rgba(10,32,48,.28);   /* sheets and lightbox only */

  /* ---- Motion ---- */
  --ease-out:cubic-bezier(.16,1,.3,1);          /* expo-out: the "premium" curve */
  --ease-in-out:cubic-bezier(.65,0,.35,1);
  --ease-std:cubic-bezier(.2,0,0,1);
  --dur-1:120ms; --dur-2:200ms; --dur-3:320ms; --dur-4:600ms; --dur-5:900ms; --dur-hero:1400ms;
  --reveal-distance:32px; --parallax-max:12%;
  --stagger:80ms;

  /* ---- Z-index ---- */
  --z-base:0; --z-sticky:20; --z-nav:40; --z-fab:50; --z-sheet:60; --z-lightbox:70; --z-toast:80;
}
@media (prefers-reduced-motion: reduce){
  :root{ --dur-3:0ms; --dur-4:0ms; --dur-5:0ms; --dur-hero:0ms; --reveal-distance:0px; --parallax-max:0%; }
}
/* Dark sections use .theme-dark to swap roles, not new colours */
.theme-dark{
  --bg:var(--navy-900); --surface:var(--navy-800); --surface-alt:var(--navy-950);
  --ink:var(--sand-50); --ink-muted:var(--ink-inverse-muted); --border:var(--navy-700);
  --link:var(--teal-300);
}
/* Product theming: set on <body> or a section */
[data-product="bitumen"]{ --product:var(--bitumen-950); --product-ink:var(--sand-50); --product-tint:var(--bitumen-800); }
[data-product="sulfur"]{  --product:var(--sulfur-400);  --product-ink:var(--navy-900); --product-tint:var(--sulfur-100); }
[data-product="energy"]{  --product:var(--energy-600);  --product-ink:var(--white);    --product-tint:var(--teal-100); }
```

Brand names for these tokens (as used in BRAND-GUIDELINES.md): horizon-navy = navy-900,
tigris-teal = teal-600, euphrates-teal = teal-300, sunrise-amber = amber-500,
amber-ink = amber-700, dawn-sand = sand-50, mountain-sand = sand-200, line = sand-300,
sulfur-yellow = sulfur-400, bitumen-black = bitumen-950. These hex values match the kit's
`templates/brand.css`; the other steps extend the same hues.

Fonts: self-host the 11 WOFF2 files from `sarh-alofuq-brand-kit/templates/fonts/`
(IBM Plex Sans Arabic 400/500/600/700 in Arabic and Latin subsets; Noto Kufi Arabic
600/700/800, Arabic subset only), split by unicode-range exactly like the `@font-face`
rules in `templates/brand.css`. Kufi has no Latin subset, so Latin inside a Kufi headline
falls back to Plex, which is intended. `font-display: swap`. Preload only Plex Arabic 400
(Arabic subset) and Kufi 800.

Map tokens into Tailwind v4 with `@theme` so utilities like `bg-navy-900`, `text-ink`,
`p-s-5`, `rounded-md`, `ease-out` resolve to the variables. Use CSS logical properties
(`margin-inline-start`, `inset-inline-end`, `ps-`/`pe-` utilities) everywhere so RTL/LTR flip
without overrides.

# COMPONENT LIBRARY
Build each as a Blade component (`resources/views/components/...`) or Livewire component
where noted. Build a hidden route `/{locale}/_components` (staff only, noindex) that renders
every component in every state, in AR and EN, light and dark. That page is the design
system's living documentation.

## Foundations
- `x-container` (size: default|wide|text), `x-section` (theme: light|alt|dark|deep|product,
  padding: default|tight|none), `x-stack`, `x-grid` (cols responsive).
- `x-eyebrow` — Latin caps, 12px, tracking .2em, teal (teal-300 on dark). Arabic eyebrows
  are 14px medium without tracking.
- `x-heading` (level 1–4, as: h1–h4, display: bool) — chooses Kufi for AR, Plex SemiBold for EN.
- `x-ltr` — wraps codes/numbers: `<span dir="ltr" class="ltr">60/70</span>`.
- `x-icon` — inline SVG sprite (Lucide-style 1.5px stroke). Includes whatsapp, arrow (flips in
  RTL), download, zoom, close, ship, drum, bag, flask, shield-check, globe, phone, mail.

## Brand motifs (SVG, inherit currentColor, aria-hidden)
- `x-motif.horizon-arcs` (count 1–3, tone) — thin concentric half-ellipses from bottom edge.
- `x-motif.horizon-rule` — hairline with amber sunrise dot (dot position: center|start|end).
- `x-motif.rivers` — two teal curves entering from both sides meeting at bottom centre;
  draws itself with stroke-dashoffset on reveal.
- `x-motif.base-band` — navy band → amber step → teal end; used at footer top and on the
  quote sheet.
- `x-motif.landscape` — sun disc + two peaks + horizon bar, for the hero/campaign only.

## Navigation
- `x-nav` — sticky. Over the hero it is transparent with reverse logo; after 80px scroll it
  becomes solid navy-900 with compact height (--nav-h-compact), transition --dur-3 --ease-out.
  Items: Products (mega-menu), Quality, Logistics, Markets, About, Contact. End side:
  language switch (AR | EN), "Client login" (hidden by feature flag until phase 3),
  primary CTA "Request quotation".
- `x-mega-menu` — Products panel: one large image tile per category with product colour edge,
  plus a list of top grades. Opens on hover (desktop, 120ms intent delay) and click; Esc closes;
  focus trapped; arrow-key navigation.
  As built: removed at the owner's request (December 2026). Products is a plain link to
  `/products`, like the other items, on desktop and in the mobile menu.
- `x-mobile-menu` — full-screen navy sheet, large Kufi links staggered in (--stagger), language
  switch and WhatsApp CTA pinned at the bottom.
- `x-lang-switch` — keeps the same page (route localization), sets `<html lang dir>`.
- `x-breadcrumbs` — with JSON-LD BreadcrumbList.
- `x-footer` — base band on top, 4 columns (company + tagline, products, company links,
  contact), legal name in full Arabic + English, CR number slot, social links,
  © year. Mark watermark at 4% opacity.

## Hero and storytelling
- `x-hero.cinematic` — 100svh. Media layer: `<video>` (muted, loop, playsinline, poster)
  served only when `navigator.connection.saveData` is false and effectiveType is 4g, else a
  high-res AVIF image with a slow 1.0→1.06 scale over 12s (Ken Burns). Navy scrim. Content:
  eyebrow, display headline (words reveal one by one, 80ms stagger, y 32px→0, opacity 0→1,
  --ease-out, --dur-5), subline, two CTAs (primary amber "Explore products", ghost
  "Request quotation"), scroll cue (thin line + "Scroll" animating). Horizon arcs at bottom.
- `x-statement` — full-width large Kufi sentence that reveals line by line on scroll
  ("From the rivers of Mesopotamia to the markets of the world").
- `x-product-showcase` — the signature section. Pinned (ScrollTrigger pin) for 3 screens:
  each product takes the full viewport in turn — huge macro image, product name in display
  size, 3 key facts, "View grades" link. Background colour cross-fades to the product colour
  (bitumen black, sulfur yellow, energy teal). On mobile: simple vertical stack, no pinning.
- `x-stat-row` — 3–4 figures that count up once when visible (e.g. markets served, MT/year
  capacity, years of experience, ports). Figures come from admin settings; hide if empty.
- `x-feature-list` — numbered features (01, 02…) with top rule; for "Why Sarh Al-Ofuq".
- `x-split` — image one side, text the other; image reveals with clip-path inset
  (100%→0) on scroll; flips side in RTL.
- `x-markets-map` — inline SVG map (Middle East + South/East Asia) with teal routes drawing
  from Iraq (Umm Qasr / Basra) to markets; tooltips per market; static fallback image.
- `x-logo-strip` — inspection partners / certificates (only real ones; placeholders hidden).
- `x-cta-band` — navy band with rivers motif, headline, primary CTA + WhatsApp CTA.

## Product browsing
- `x-product-card` (ADR 0025, replaced `x-category-card`) — large portrait card (4:5). Image fills; on hover the image scales 1.04
  over --dur-4 and a product-colour bar grows along the bottom edge; title, short line,
  grade count, arrow. Entire card is one link.
- `x-grade-card` — image (4:3), grade name in LTR (e.g. "60/70"), standard (ASTM D946),
  3 key specs as a mini table, packing icons (drum, bulk, jumbo bag), two actions: "Details"
  and a compact "Request quote" (WhatsApp icon). Hover lifts 2px with --shadow-1.
- `x-filter-bar` (Livewire) — chips for standard, packing, origin; sort; result count;
  updates URL query string; no full reload.
- `x-gallery` — main image + thumbnail rail; swipe on touch; keyboard arrows; counter "3 / 8";
  each slide has its caption (what the photo shows) and, optionally, the grade it belongs to.
  Click opens `x-lightbox`.
- `x-lightbox` (PhotoSwipe) — full screen, pinch/zoom, caption bar with grade + specs summary
  and a "Request quotation for this" button that carries the CURRENT image into the quote.
- `x-spec-table` — two columns (property | value + unit | test method), grouped
  (Physical, Thermal, Composition, Packing & Logistics). Values LTR. Zebra on surface-alt.
  "Typical values; final specs per contract and inspection certificate" note.
- `x-packing-options` — selectable tiles (drums 180 kg, jumbo bags 1 MT, bulk, flexitank…)
  with icon and short text; used in both detail and quote form.
- `x-download-card` — spec sheet / MSDS PDF with size and language.
- `x-sticky-quote-bar` — on grade detail (mobile), pinned bottom bar: grade name + amber
  "Request quotation" button. Hides on scroll down, shows on scroll up.

## Quote and WhatsApp
- `x-quote-sheet` (Livewire) — right-side drawer on desktop (left in LTR), bottom sheet on
  mobile (drag handle, snap points 60% / 95%). Top: the selected image thumbnail, product,
  grade, 3 key specs (all prefilled, read-only, with "change" link). Fields: full name*,
  company*, country* (ISO alpha-3 select, flags optional), city / destination port*,
  WhatsApp/phone* (intl-tel-input, E.164), email, quantity* (number + unit MT), packing*
  (tiles), Incoterm (FOB, CFR, CIF, CPT, DAP, EXW, FCA), delivery window (month picker),
  payment preference (L/C, TT advance, CAD), notes. Consent checkbox for being contacted.
  Validation inline, Arabic and English messages. Honeypot + Cloudflare Turnstile.
  Remembers name/company/country/phone in localStorage for the next request (with a
  "Not you? Clear" link).
- `x-whatsapp-fab` — floating round button, bottom inline-end, 56px, navy with white
  WhatsApp glyph (green only in the glyph); expands to "Chat with sales" on hover; hidden
  while the quote sheet is open. Opens a generic prefilled message with the current page.
- `x-quote-success` — confirmation with request number (QR-YYYYMMDD-NNNN), summary card,
  "Open WhatsApp" button (if the popup was blocked), "Continue browsing".

## UI primitives
- `x-button` (variant: primary amber | secondary navy | ghost | link | whatsapp;
  size: sm 40px | md 48px | lg 56px; icon start/end; loading state with spinner;
  disabled). Hover: background shift --dur-2; active: scale .98. Arrow icons flip in RTL.
- `x-input`, `x-select`, `x-textarea`, `x-phone-input`, `x-number-unit`, `x-checkbox`,
  `x-radio-tiles`, `x-field` (label, hint, error, required marker). Min height 48px,
  1.5px border, focus ring 3px teal at 18%.
- `x-badge` (neutral, product, status), `x-chip` (filter), `x-tag`.
- `x-tooltip`, `x-toast` (Livewire events), `x-modal`, `x-drawer`, `x-tabs`, `x-accordion`
  (FAQ), `x-skeleton` (shimmer disabled in reduced motion), `x-empty-state`, `x-pagination`.
- `x-image` — wraps Spatie responsive images: `<picture>` with AVIF/WebP/JPEG `srcset`,
  `sizes`, width/height to stop layout shift, `loading="lazy"` except LCP image
  (`fetchpriority="high"`), blurred tiny placeholder (base64 LQIP) that fades out.

## Motion system (put it in resources/js/motion.js)
- Attribute API: `data-reveal="fade-up|fade|clip|words|lines|scale"`,
  `data-reveal-delay`, `data-parallax="0.1"`, `data-count-to="120"`.
- One IntersectionObserver/ScrollTrigger batch for all reveals; animate transform and opacity
  only; will-change applied just before and removed after.
- Page transitions: Livewire `wire:navigate` with a 300ms navy curtain wipe + logo mark fade.
- Respect `prefers-reduced-motion`: no parallax, no pinning, no video autoplay, instant reveals.
- Budget: no animation may block input; total JS for motion < 60 KB gzip.

> As built (ADR 0002, section 7): calmer at the owner's request. Native scrolling (no
> Lenis), `data-reveal` with `fade-up`, `fade` and `draw` only, whole blocks with a 12px
> rise and delays capped at 180ms. No word or line splitting, count-up, parallax or page
> curtain. The hero's opening is the one staged moment.

# DATA MODEL (migrations + Eloquent models + factories + seeders)
Translatable fields are JSON (`{"ar": "...", "en": "..."}`).

- `product_categories`: id, slug (unique), name*, tagline*, description*, product_color
  (enum: bitumen|sulfur|energy|custom), hero media (via medialibrary), sort, is_published,
  seo_title*, seo_description*, timestamps, soft deletes.
- `products` (grades): id, category_id, slug (unique per category), name* (e.g. "Bitumen
  60/70"), grade_code (e.g. "60/70", LTR), standard (e.g. "ASTM D946 / EN 12591"),
  summary*, description* (rich text), origin* (e.g. Iraq, Iran, UAE), loading_ports (json
  list), min_order_mt (decimal), packing_options (json list of keys), key_specs (json:
  three spec ids to show on cards), is_featured, is_published, sort, seo_*, timestamps,
  soft deletes.
- `spec_definitions`: id, key (penetration, softening_point, ductility, flash_point,
  density, solubility, purity, moisture, ash, acidity, particle_size…), label*, unit, test_method,
  group (physical|thermal|composition|logistics), sort.
- `product_specs`: id, product_id, spec_definition_id, value_min, value_max, value_text,
  is_typical (bool), sort. (Render "50–70", "≥ 100", "99.5% min" from these.)
- `media` (spatie): per product collections `gallery` (with custom properties: caption*,
  alt*, shot_type: product|packing|loading|lab|storage), `hero`, `spec_sheet` (PDF), `msds`.
- `packing_types`: key, name*, description*, icon. (drums_180kg, jumbo_bag_1mt, bulk_vessel,
  bulk_truck, flexitank, bitubag…)
- `markets`: country_iso3, name*, is_active, notes, map coordinates.
- `quote_requests`: id, reference (QR-YYYYMMDD-NNNN, unique), locale, product_id (nullable),
  product_snapshot (json: name, grade, specs, image url at time of request), media_id
  (nullable: the image they were viewing), customer_name, company, country_iso3, city,
  destination_port, phone_e164, email, quantity_mt, packing_key, incoterm, delivery_window,
  payment_terms, notes, consent_at, status (new|contacted|offer_sent|won|lost|spam),
  assigned_to (user_id), source_url, utm_source/medium/campaign, ip_hash, user_agent,
  whatsapp_opened_at, client_id (nullable, phase 3), timestamps.
- `quote_notes`: quote_request_id, user_id, body, timestamps.
- `settings` (spatie/laravel-settings): whatsapp_number_e164, whatsapp_message_template_ar/en,
  sales_email, office address*, map embed, social links, stats figures, cr_number,
  feature flags (client_portal, price_board).
- `pages` + `page_blocks` (simple block builder in Filament: hero, statement, split,
  feature-list, stat-row, cta-band, rich-text, gallery) so about/quality/logistics content is
  editable without code.
- `users` (staff) with roles. `activity_log` (spatie/laravel-activitylog) on all models.

Phase-ready tables (create in phase 2–4, design now so references fit):
- `clients` (companies) and `client_users` (guard `client`), `client_addresses`.
- `documents`: id, reference (e.g. SO-20261219-JOR-000003-O), type (O|C|P|I|A), date,
  country_iso3, serial (int), revision (int, null for first issue), parent_document_id,
  client_id, quote_request_id, status (draft|sent|accepted|rejected|expired|cancelled|
  signed), currency (USD), incoterm, payment_terms, validity_until, totals, pdf_path,
  accepted_by_name, accepted_at, accepted_ip, timestamps.
  Unique (country_iso3, serial, type, revision).
- `document_lines`: document_id, product_id, description*, quantity_mt, unit_price_usd,
  packing_key, specs_snapshot json.
- `serial_counters`: country_iso3 (PK), last_serial. Allocate with `SELECT ... FOR UPDATE`
  inside a transaction. Never reuse. Offer → contract keeps serial; revisions add -R1, -R2.
  Format: `SO-{Ymd}-{ISO3}-{serial padded 6}-{type}[-R{n}]`. Saudi Arabia = SAU (never KSA).
- `orders`, `shipments` (mode vessel|truck|rail, vessel name/IMO or truck plates, B/L no.,
  loading port, discharge port, ETD, ETA, status timeline), `shipment_events`
  (status, note, at, visible_to_client), `order_documents` (B/L, inspection certificate,
  COO, invoice; private disk; signed URLs).

# WHATSAPP QUOTE FLOW (exact behaviour)
1. Visitor taps "Request quotation" on a grade card, grade page, or inside the lightbox.
   The sheet opens with product_id and the current media_id preselected.
2. On submit (Livewire action): validate → rate-limit (5/min/IP, 20/day/phone) → Turnstile
   verify → create `quote_requests` row (status new, snapshot of product and specs) →
   dispatch `QuoteRequested` event (queued listeners: email to sales, Slack/Telegram
   notification optional, activity log).
3. Build the message from the admin template (per locale), URL-encode with
   `rawurlencode`, and return `https://wa.me/{whatsapp_number_e164 without +}?text=...`.
4. Browser opens the link in the same tick as the click (avoid popup blockers: open a blank
   window synchronously on click, then set its location after the Livewire response; fallback
   to the success page's "Open WhatsApp" button). Mark `whatsapp_opened_at` via a beacon.
5. Message template (Arabic default; English mirror). Keep it under ~1,500 characters:

```
السلام عليكم، أرغب بطلب عرض سعر من صرح الأفق
رقم الطلب: QR-20261220-0042

المنتج: بيتومين 60/70
المواصفة: ASTM D946
أهم المواصفات: الاختراق 60–70 · نقطة التليّن 49–56 °C · الوميض ≥ 250 °C
الكمية: 5,000 MT
التعبئة: براميل 180 كغم
الشروط: CIF · ميناء الوجهة: Aqaba, JOR
الفترة: فبراير 2027

الاسم: ...
الشركة: ...
البلد: الأردن
الهاتف: +962 ...

صورة المنتج: https://<domain>/m/abc123
رابط المنتج: https://<domain>/ar/products/bitumen/60-70?q=QR-20261220-0042
```

   WhatsApp links cannot attach files, so we send a short image URL. Make `/m/{hash}` a
   public route that 302s to the large WebP and serves proper Open Graph tags
   (og:image 1200×630 rendition) so WhatsApp shows a rich preview card. The product URL also
   has full OG tags (image, title "Bitumen 60/70 — Sarh Al-Ofuq", description = key specs).
6. Staff see the request in Filament instantly (database notifications + badge count) and in
   WhatsApp. One click in admin: "Reply on WhatsApp" opens wa.me/{customer phone} with a
   greeting template that quotes the QR reference.
7. Phase 5 option: WhatsApp Cloud API (Meta) for template messages and two-way sync into
   the admin inbox. Keep a `WhatsAppChannel` interface so we can swap from wa.me links to API
   without touching UI.

# ADMIN (Filament 5 at /admin)
- Login with email + password, 2FA (TOTP) required for owner/admin. IP allow-list optional.
- Dashboard: new quotes today/week, by product, by country, conversion funnel, latest 10
  requests, server health widget.
- Resources: Categories, Products (grades) with tabs (General · Specs repeater using
  spec_definitions · Gallery with drag-to-reorder, captions AR/EN, alt AR/EN, shot type,
  focal point picker · Documents · SEO with live Google/WhatsApp preview), Spec definitions,
  Packing types, Markets, Pages & blocks, Quote requests (table with filters by status,
  product, country, date; kanban board view; detail with snapshot, image, notes, timeline,
  assign, change status, "Reply on WhatsApp", "Create offer" (phase 2)), Users & roles,
  Settings (WhatsApp number, templates with live preview of the final message, contact info,
  stats, feature flags), Activity log, Backups (spatie backup list + "run now").
- Image upload: accept JPG/PNG/HEIC/WebP up to 25 MB; strip EXIF GPS; generate renditions
  (thumb 400, card 800, large 1600, xl 2400, og 1200×630) in AVIF + WebP + JPEG on the queue;
  warn if the original is under 2000px wide.
- Translation completeness indicator on each record (AR ✓ EN ✗).
- Bulk actions: publish/unpublish, reorder, export quotes to XLSX.

# PAGES AND CONTENT
- Home: cinematic hero → statement → product showcase (pinned) → featured grades
  (horizontal scroll rail) → why us (4 numbered features: Sourcing, Quality & inspection,
  Logistics & ports, Documentation & trade finance) → stats → markets map → quality strip →
  CTA band → footer.
- Products index: 3 large category cards + short intro.
- Category: product-colour hero band with macro image, intro, filter bar, grade grid,
  FAQ accordion (packing, inspection, payment, lead time), CTA band.
- Grade detail: gallery (left/right by locale) + sticky info column (name, standard, key
  specs, packing tiles, origin, loading ports, MOQ, primary CTA, WhatsApp secondary, spec
  sheet download) → full spec table → packing & loading photos → related grades.
- About, Quality, Logistics, Markets, Contact: block-built pages; contact has office map
  (static image linking to Google Maps to avoid heavy embeds), WhatsApp, email, hours
  (Sun–Thu, Baghdad time).
- Seed real starter content: Bitumen 60/70, 80/100, 40/50, 85/100, PG 64-22, cutback MC-30,
  emulsion CSS-1 (only publish the ones we sell; others draft); Sulfur granular, lump,
  powder, liquid; Energy: base oil, fuel oil, paraffin wax (drafts). Use realistic typical
  spec values with "typical" flags and standards. Mark everything as draft until reviewed.

# SEO, SHARING, ANALYTICS
- Per page: title, description, canonical, hreflang ar/en/x-default, OG + Twitter cards,
  JSON-LD (Organization with legal name and logo, Product per grade with brand, category,
  additionalProperty for specs, BreadcrumbList, LocalBusiness on contact).
- Sitemap per locale, robots.txt, clean slugs (Latin slugs in both locales).
- Analytics: Plausible or Umami (self-hosted on the same VPS, cookieless). Track events:
  quote_open, quote_submit, whatsapp_open, spec_download, lang_switch.

# ACCESSIBILITY
WCAG 2.2 AA: contrast checked with tokens (amber never as small text on white: use
--accent-ink), visible focus (3px amber), keyboard for menus, galleries, sheet and lightbox,
focus trap and return, aria-live for form errors, alt text required in admin, captions for
video (or video is purely decorative and aria-hidden), touch targets ≥ 44px, skip link,
`lang` and `dir` correct on every page and on mixed spans.

# PERFORMANCE BUDGET
- Lighthouse mobile ≥ 90 on Home, Category, Grade. LCP < 2.5s on 4G, CLS < 0.05, INP < 200ms.
- Hero video ≤ 4 MB (H.264 + AV1/WebM, 1080p, 8–12s loop), not loaded on Save-Data/3G.
- JS ≤ 150 KB gzip on first load; CSS ≤ 50 KB gzip; fonts subset and preloaded (2 files).
- Full-page cache for public pages (spatie/laravel-responsecache), busted on model save.
- Nginx serves media with long cache headers and `immutable` hashed names; Brotli/gzip on.
- Eager-load relations; no N+1 (enable `Model::preventLazyLoading()` outside production).

# SECURITY
- HTTPS only, HSTS, CSP with nonces (allow wa.me, Turnstile, analytics host), X-Frame-Options
  DENY, Referrer-Policy strict-origin-when-cross-origin, Permissions-Policy.
- CSRF everywhere, validated + sanitized inputs (rich text through HTML Purifier),
  rate limits on quote and login, Turnstile, honeypot.
- Uploads: mime sniffing, size limits, re-encode images, private disk for documents,
  signed temporary URLs.
- Store IP as salted hash; privacy policy explains what we keep and why; delete spam after
  30 days; export/delete a client's data on request.
- Secrets only in .env (never committed); APP_DEBUG=false in production; separate DB user
  with least privileges; Filament behind 2FA; login throttling; activity log on admin actions.
- Dependabot/Renovate + `composer audit` + `npm audit` in CI.

# REPOSITORY, CI/CD AND DEPLOYMENT
> As built (ADR 0008): the owner's VPS runs Coolify, so the site ships as one Docker image
> (`Dockerfile`, `docker/`) instead of Deployer and host nginx, PHP-FPM and Supervisor
> files. Staging on `main` and production on `v*` tags stay; `docs/RUNBOOK.md` covers
> Coolify, Cloudflare, releases, rollback and restores.
- Monorepo: Laravel app at root; `docs/` with this spec, ADRs and the runbook.
  `sarh-alofuq-brand-kit/` stays the brand source; the app copies what it needs.
- GitHub Actions: on PR → Pint, Larastan, Pest, build assets. On push to `main` → deploy to
  staging; on tag `v*` → deploy to production.
- Zero-downtime deploys with Deployer (deployer.org) recipe `laravel`: releases/ +
  current symlink, shared .env and storage, `php artisan migrate --force`,
  `optimize`, `filament:optimize`, `queue:restart`, `horizon:terminate`, reload PHP-FPM.
- Target server: Contabo VPS, Ubuntu 24.04 LTS, Nginx, PHP 8.4-FPM, MariaDB 10.11, Redis 7,
  Supervisor, Certbot (Let's Encrypt), UFW, Fail2ban. Cloudflare in front for DNS, CDN and
  WAF (free plan) is recommended but optional.
- Provide: `deploy.php`, Nginx site config, PHP-FPM pool config, Supervisor configs for
  Horizon and the scheduler, a `docs/RUNBOOK.md` for server setup, backup restore, and
  rollback.

# DELIVERY ORDER (one PR per step, each with tests and screenshots AR + EN, mobile + desktop)
1. Skeleton, auth, roles, localization, tokens.css, fonts, Tailwind mapping, base layout,
   nav, footer, `_components` page.
2. Component library complete (all states), motion.js, image component.
3. Data model, migrations, seeders, Filament resources for catalogue + media pipeline.
4. Public catalogue pages: products, category, grade detail, gallery, lightbox, spec table.
5. Quote sheet, quote_requests, WhatsApp link builder, /m/{hash} OG route, notifications,
   admin quote pipeline.
6. Home cinematic sections, content pages with block builder, markets map.
7. SEO, analytics, accessibility pass, performance pass (report Lighthouse scores).
8. Deployment configs, CI/CD, backups, health checks, runbook. Deploy to staging.

# ACCEPTANCE CRITERIA (phase 1 is done when all pass)
- [ ] /ar and /en render every page; switching language keeps the page; dir/lang correct.
- [ ] From Home, a mobile user reaches WhatsApp with a full prefilled request in ≤ 3 taps
      after choosing a grade, and the request exists in admin with the image they viewed.
- [ ] The WhatsApp message shows a rich preview of the product image.
- [ ] Staff can add a new grade with 10 photos, specs and AR/EN text in under 10 minutes
      without a developer, and it appears on the site with responsive images.
- [ ] Lighthouse mobile ≥ 90 on Home, Category, Grade (report attached).
- [ ] Reduced-motion users get a calm, fully usable site.
- [ ] Nightly backups (DB + media) to off-server storage, restore tested once.
- [ ] No raw hex colour outside tokens.css (CI grep check).

# QUESTIONS
Ask me only for: the WhatsApp Business number, domain, real product list and photos, and
the inspection partners we can name. Use clearly marked placeholders for everything else
and keep going.
````

---

# PART C · REFERENCE

## C1. Contabo server runbook (summary)

> As built, the server runs Coolify and the steps are in `docs/RUNBOOK.md` (ADR 0008).
> The plan size, region, backup policy and monitoring below still apply.

Recommended plan: **Cloud VPS 20 or higher** (6 vCPU, 12 GB RAM, NVMe) for app + DB + Redis + Chromium for PDFs on one box. Choose the EU (Germany) or Singapore region nearest your buyers; for Iraq/Gulf, EU Germany is usually the lower-latency choice. Put Cloudflare in front for CDN and DDoS.

1. **Base:** Ubuntu 24.04 LTS. Create a sudo user `deploy`, SSH keys only, disable root login and password auth, change nothing else exotic. `ufw allow OpenSSH, 80, 443`. Install `fail2ban`, `unattended-upgrades`. Set timezone `Asia/Baghdad`.
2. **Stack:** Nginx; PHP 8.4-FPM (ondrej/php PPA) with extensions: bcmath, ctype, curl, dom, fileinfo, gd or imagick, intl, mbstring, mysql, pdo, redis, xml, zip, opcache; Composer; Node 24 LTS (build only, or build in CI and ship assets); MariaDB 10.11 LTS (Ubuntu's `mariadb-server` package, then `mariadb-secure-installation`); Redis 7; Supervisor; Chromium + Puppeteer for Browsershot (phase 2); image tools (jpegoptim, optipng, pngquant, gifsicle, libavif-bin, webp).
3. **App layout:** `/var/www/sarh-alofuq/{releases,shared,current}`. Nginx root `current/public`. PHP-FPM pool `sarh` running as `deploy`, `pm=dynamic`, `pm.max_children` sized to RAM (~ 20 for 12 GB with DB on box). OPcache on with `validate_timestamps=0` (reload on deploy).
4. **SSL:** Certbot `--nginx` for `domain` and `www`, auto-renew timer. If Cloudflare proxied: Full (strict) mode, and use a Cloudflare Origin certificate or keep Let's Encrypt.
5. **Nginx essentials:** HTTP/2 (and HTTP/3 if available), Brotli/gzip, `client_max_body_size 30m`, long cache for `/build/` and `/media/`, deny dotfiles, security headers, rate-limit zone for `/livewire/` and `/admin/login`.
6. **Workers:** Supervisor program for `php artisan horizon`; cron `* * * * * php artisan schedule:run`.
7. **Backups (3-2-1):** spatie/laravel-backup nightly at 02:00 Baghdad: MariaDB dump + `storage/app/media` → Contabo Object Storage (S3) **and** a second off-site target (Backblaze B2 or Google Drive). Keep 7 daily, 4 weekly, 6 monthly. Also enable Contabo snapshots before every big change. Test a full restore on a fresh VPS once per quarter.
8. **Monitoring:** spatie/laravel-health (disk, DB, Redis, queue, backups, SSL expiry) with alerts to email/Telegram; UptimeRobot or Better Stack ping on `/up`; Sentry for errors; logrotate.
9. **Staging:** same server, separate vhost `staging.domain`, separate DB and Redis prefix, basic-auth protected, `noindex`.

## C2. Security checklist

- [ ] SSH keys only, root login off, fail2ban on, UFW on.
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, unique `APP_KEY`, `.env` 600 permissions.
- [ ] DB user only has rights on its own schema, bound to localhost.
- [ ] Redis bound to localhost with a password.
- [ ] Admin 2FA, strong passwords, login throttling, optional IP allow-list.
- [ ] CSP and security headers verified on securityheaders.com (A or better).
- [ ] Turnstile + rate limits on the quote form; spam status in admin.
- [ ] Uploaded files re-encoded; documents on private disk with signed URLs.
- [ ] Automatic security updates; monthly `composer update` with tests.
- [ ] Backups encrypted (spatie backup password) and restore tested.

## C3. Photo and video brief (this makes or breaks the "Mercedes" feeling)

| Shot list | Notes |
| --- | --- |
| Hero film, 8–12 s loop | Slow drone over a terminal at golden hour, tanker at berth, horizon line. No faces, no text. Shot in 4K, delivered 1080p. |
| Bitumen macro | Glossy flowing bitumen, pour from a ladle, drum surface reflections. Dark background, warm side light. |
| Sulfur macro | Yellow granules/lumps close-up, crystals in light, a hand holding granules (gloved). Clean dark-navy or sand backdrop. |
| Packing | New drums in rows, jumbo bags stacked, bulk loading, labelling with our brand. |
| Lab & quality | Penetration test, softening point ring-and-ball, sample bottles with our label, inspector at work. |
| Logistics | Trucks with seals, port cranes, B/L paperwork on a desk with our letterhead. |
| Office | Our office in Baghdad, people at work, the logo on the wall. |

Format: RAW → edited, slight desaturation, warm daylight, consistent grade (same LUT across all shots). Minimum 3000 px on the long side. Every image gets AR + EN caption and alt in admin. Until the shoot happens, use clearly-licensed placeholders and replace them before launch.

## C4. Decisions still open

| # | Decision | Recommended default |
| --- | --- | --- |
| 1 | Domain | `sarhalofuq.com` (unconfirmed in the brand kit) |
| 2 | WhatsApp Business number | One sales number, shown in E.164 |
| 3 | Database | **Decided 20 December 2026: MariaDB 10.11 LTS** (native Debian/Ubuntu package, Laravel `mariadb` driver). Production and CI moved to MariaDB 12.3 in step 8 (ADR 0008 §6). |
| 4 | Cloudflare in front of Contabo | Yes, free plan, DNS + CDN + WAF |
| 5 | Show prices on the site | No in phase 1–3. Quotes only. Revisit "indicative price board" in phase 5 |
| 6 | Which grades go live first | Bitumen 60/70 and 80/100, Sulfur granular and lump |
| 7 | Inspection partners we can name | Only those with a signed relationship (e.g. SGS) |

## C5. Why Laravel and not a static site

- Admin: staff add grades, photos and specs themselves (Filament).
- No lost leads: each WhatsApp request is also a database record with the exact image and specs.
- Deal system: the SO numbering (`SO-YYYYMMDD-CCC-NNNNNN-T[-Rn]`) moves from Excel into the app with safe serial allocation, then offers, contracts and invoices are generated from the same data and brand templates.
- Client portal and order tracking need accounts, permissions and private documents.
- One server you control (Contabo), no platform lock-in.

## C6. Development environment (verified 20 December 2026)

| Tool | Version | Notes |
| --- | --- | --- |
| OS | Debian 12 (bookworm) | Developer workstation. No passwordless sudo: the owner runs system installs |
| PHP | 8.4.29 CLI + FPM | deb.sury.org packages. Extensions include bcmath, curl, dom, exif, fileinfo, gd, imagick, intl, mbstring, opcache, pcntl, pdo_mysql, pdo_sqlite, redis, xml, zip |
| Composer | 2.11.4 | `/usr/local/bin/composer` |
| MariaDB | 10.11.19 | Debian package. Local databases `sarh_alofuq` and `sarh_alofuq_test`, user `sarh`@localhost; the password lives only in the local `.env` |
| Redis | 7.0 | Debian package, `redis-server` service |
| Node / npm | 24 LTS | via nvm |
| Image tools | jpegoptim, optipng, pngquant, gifsicle, webp, libavif-bin | For spatie/image-optimizer and the AVIF/WebP renditions |
| Browser | Google Chrome | For Browsershot PDFs (phase 2) and screenshots; Playwright installs its own Chromium for browser tests |
| Docker | 20.10 | Available, not required |

Tests run on in-memory SQLite by default; a MariaDB test run uses `sarh_alofuq_test`.

Versions referenced: Laravel 13 (current major, released March 2026; Laravel 14 expected around Q1 2027). Checked on Packagist and npm on 20 December 2026: Laravel 13.48, Livewire 4.4, Filament 5.12, Pest 5.4, Larastan 3.16, Tailwind CSS 4.3, Vite 8.4, GSAP 3.15, Lenis 1.3, Swiper 14.5, PhotoSwipe 5.4. This stack needs PHP 8.4 (Laravel alone accepts 8.3+). Check the latest minor versions when you start.
