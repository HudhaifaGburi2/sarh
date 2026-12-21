# ADR 0002: Motion, images and page navigation

- Status: accepted, sections 1 to 4 updated on 21 December 2026 (section 7)
- Date: 20 December 2026
- Context: `docs/website-build-prompt-and-vision.md` (v1.1), delivery step 2

Step 2 adds the motion system, the image component and the rest of the UI primitives.
This record covers where the build differs from the spec, or where the spec leaves a
choice open, and why.

## 1. Reveals use IntersectionObserver and CSS, not GSAP

The spec names GSAP 3 with ScrollTrigger for scroll reveals and the hero. It also sets two
budgets: motion JavaScript under 60 KB gzip, and all first-load JavaScript at most 150 KB
gzip.

Measured in this build:

| Part | gzip |
| --- | --- |
| Livewire 4 with Alpine (needed on every page) | about 86 KB |
| `app.js` as a whole, including Livewire, `motion.js` and `ui.js` | 98.6 KB |
| `motion.js` | 1.8 KB |
| `ui.js` (dialog, tabs, toasts, tooltip, lazy image) | 0.9 KB |
| Lenis, a separate chunk loaded on desktop only | 6.9 KB |
| GSAP with ScrollTrigger, if added | about 46 KB |

Adding GSAP to every page would put first-load JavaScript at about 145 KB, leaving no
room for galleries, the map or analytics. Reveals are opacity and transform transitions,
and CSS does them well, so:

- `motion.js` implements the spec's attribute API (`data-reveal` with `fade-up`, `fade`,
  `clip`, `words`, `lines` and `scale`; `data-reveal-delay`; `data-parallax`;
  `data-count-to`) with one shared IntersectionObserver and CSS transitions. It adds
  `will-change` just before an animation and removes it afterwards.
- Step 6 adds GSAP, through a dynamic `import()` on the pages that have pinned or scrubbed
  sections (the home hero, the "how we work" timeline). It will not be in the first-load
  bundle. *Superseded by ADR 0006: the pinned showcase uses CSS sticky and an
  IntersectionObserver, and GSAP is not added.*

## 2. Content is never hidden without JavaScript

Reveal targets start hidden only while `<html>` has the `motion` class. An inline script
in `<head>` adds the class unless the visitor prefers reduced motion. It removes the class
again after 3 seconds if `motion.js` has not started, so a failed script load cannot
leave a page blank. With reduced motion, reveals are instant, parallax and counters do not
run, the shimmer on skeletons stops, and Lenis does not load.

`wire:navigate` copies the `<html>` attributes from the next page, which would drop the
`motion` class. `motion.js` restores it in Livewire's `onSwap` hook, before the new page
paints.

## 3. Lenis on fine pointers only

*Superseded by section 7: scrolling is native everywhere.*

Lenis is imported on demand when the device has a fine pointer and the visitor allows
motion. Touch devices keep native scrolling, which is already smooth and is what people
expect on a phone. Lenis pauses while a dialog is open or the mobile menu locks scrolling.
Elements with `data-lenis-prevent` keep native scrolling.

## 4. Page transitions with `wire:navigate`

*The curtain is removed by section 7; prefetching on hover stays.*

Internal links in the header, footer and buttons use `wire:navigate.hover`, which
prefetches on hover. A persisted navy curtain covers the page for 300 ms with the logo
mark while the next page loads, then retracts. The language switch is a normal link: it
changes `lang` and `dir`, and the fonts preloaded for each locale, so it reloads the
whole page.

## 5. Images: one component now, two sources

`x-image` renders a `<picture>` with AVIF and WebP sources, a JPEG `srcset`, `sizes`,
`width` and `height`, and a blurred base64 placeholder that fades out when the image has
loaded. It is lazy by default; `priority` makes it eager with `fetchpriority="high"` for
the LCP image.

Until step 3 adds the media library, images come from `resources/images/source/` through
`php artisan sarh:images`. The command uses GD (PHP 8.4 here has AVIF and WebP). It writes
hashed files to `public/images/r/` and a manifest at `resources/images/responsive.json`.
It never upscales.

Step 3 adds `ResponsiveImage::fromMedia()`, so the same component takes Spatie media
library conversions. The two placeholder images are marked as such in their alt text, and
the photo brief replaces them.

## 6. Dialogs and other choices

- Modals and drawers use the native `<dialog>` element with `showModal()`. That gives a
  focus trap, Escape to close and an inert page behind it without a library. Focus goes
  back to the control that opened the dialog. On screens under 860 px the drawer becomes
  a bottom sheet.
- The accordion uses `<details name>`, so only one FAQ answer is open at a time, without
  JavaScript.
- Pagination shows previous, the current page and next on phones. The summary line gives
  the total.
- `x-phone-input` is a `tel` input kept left to right, with an E.164 hint. Server-side
  validation and normalisation of the number come with the quote form in step 5.
- The WhatsApp button links to the contact page until `SARH_WHATSAPP_E164` is set. The
  owner has to provide the WhatsApp Business number.

## 7. Update, 21 December 2026: calmer motion

On the live site, the owner found the scrolling hard to read and asked for motion that is
professional, smooth and clear. Captures of the home page a quarter of a second after each
scroll showed why. Headings revealed line by line, so their last lines were still pale.
Step cards faded in one after another, so one was still washed out beside the others.
Lenis added a delayed glide to every turn of the wheel.

What changes:

- Scrolling is the browser's own on every device. Lenis is removed, along with its
  `data-lenis-prevent` markers.
- `data-reveal` keeps two modes, `fade-up` and `fade`, plus `draw` for the market routes.
  A block reveals as a whole: text is never split into words or lines. The rise is 12px
  (`--reveal-distance`, was 32px), over 600ms with the expo-out curve. It starts as the
  block's top passes the bottom eighth of the screen, so it has settled by the time it is
  read. `data-reveal-delay` is capped at 180ms, and the views use 60ms steps.
- Figures show their value from the first paint: `data-count-to` and the count-up are
  removed. `data-parallax` is removed too.
- Page changes swap without the navy curtain. `wire:navigate.hover` already prefetches,
  so the next page is usually ready when the link is clicked.
- The hero's opening (`data-intro`) stays as the one staged moment. It shares
  `--stagger`, now 40ms (was 80ms), with the mobile menu links.

`motion.js` is now under 1 KB gzip (1.8 KB before), and the 6.9 KB Lenis chunk is gone. Reduced motion behaves as
before: nothing moves. `tests/Browser/PagesTest.php` checks that the page scrolls
natively and that every block on screen is fully shown a second after a scroll.

