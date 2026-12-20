# ADR 0001: Stack and platform decisions for phase 1

- Status: accepted
- Date: 20 December 2026
- Context: `docs/website-build-prompt-and-vision.md` (v1.1), delivery step 1

The spec fixes the stack. This record covers where the build differs from it, or where
the spec leaves a choice open, and why.

## 1. MariaDB 10.11 LTS instead of MySQL 8.4

Decided by the owner on 20 December 2026 (spec C4 #3). Use the `mariadb` driver
(`DB_CONNECTION=mariadb`). MariaDB stores JSON as `LONGTEXT` with a `JSON_VALID` check,
so translatable JSON columns work, but JSON indexes need generated columns. Write any
JSON path query so that it runs on MariaDB.

Tests run on in-memory SQLite during step 1, where there is no JSON or full-text code
yet. Step 3 (data model) moves the test suite to the `sarh_alofuq_test` MariaDB
database so JSON behaviour is tested on the real engine.

*Update, step 8:* production and CI run MariaDB 12.3, and the local 10.11 still works.
See ADR 0008 §6.

## 2. Current majors: Laravel 13, Livewire 4, Filament 5, Pest 5, Vite 8, Tailwind 4

All were checked against Packagist and npm on 20 December 2026. Filament 5.12 requires
Livewire ^4.4.9. Laravel 13 conventions apply: model `#[Fillable]`/`#[Hidden]`
attributes, console `#[Signature]`/`#[Description]` attributes, `PreventRequestForgery`
middleware.

Livewire's ESM build is bundled in `resources/js/app.js` together with our Alpine
components. The public layout uses `@livewireScriptConfig`; Filament keeps its own
injected scripts.

## 3. Localized routes: never `route:cache` or `optimize`

`mcamara/laravel-localization` registers each route once per locale. Laravel's own
`route:cache` (also run by `php artisan optimize`) caches one locale and 404s the other.

- `AppServiceProvider` uses `LoadsTranslatedCachedRoutes`.
- Deploys run `config:cache`, `event:cache`, `view:cache`, `route:trans:cache` and
  `filament:optimize` instead of `optimize`. Step 8's Deployer recipe overrides the
  `artisan:optimize` task accordingly.

`/ar` is the default and is always prefixed; `/` redirects to `/ar`. The
`Accept-Language` header is ignored, so first-time visitors always land on Arabic.
`/admin`, `/livewire`, `/up`, `/m/*`, `/build` and `/storage` are not localized.

## 4. Two-factor sign-in: required per role

Filament evaluates `isRequired` once when routes are registered, before any user
exists, so a role check there is always false. The panel therefore marks MFA as
required and swaps Filament's middleware for `App\Http\Middleware\EnsureStaffTwoFactor`,
which redirects only owner and admin (`config('sarh.mfa_required_roles')`) to the setup
page. Sales and editor may enable it from their profile.

## 5. Brand tokens are parsed, never repeated

`resources/css/tokens.css` is the single source of every colour. Tailwind maps
utilities to the variables (`@theme inline`), so `.theme-dark` and `[data-product]`
re-theme a subtree. PHP reads the same file through `App\Support\BrandTokens`
(Filament colours, `theme-color` meta, Livewire progress bar). A test fails the build
if a raw hex colour appears outside `tokens.css`.

## 6. Fonts: self-hosted WOFF2, preloads per locale

The 11 WOFF2 files from the brand kit are served by Vite with `font-display: swap` and
`unicode-range` subsets. Each locale preloads only the two files it paints first:
`/ar` preloads Plex Arabic 400 and Kufi 800; `/en` preloads Plex Latin 400 and 600.
Kufi is Arabic-only and never used for English headings.

## 7. Icons: one inline sprite

Lucide icons (stroke 1.5) plus Simple Icons brand marks are compiled into
`resources/views/partials/icon-sprite.blade.php` by `npm run icons`. `<x-icon>` renders
`<use href="#i-name">`. Blade Icons (pulled in by Filament) is configured so its own
`<x-icon>` component does not shadow ours (`config/blade-icons.php`).

## 8. Browser tests: Playwright server workaround

`pestphp/pest-plugin-browser` 5.3 starts `playwright run-server` with stdin closed, and
Playwright 1.63+ exits when stdin closes. `tests/Support/PlaywrightServer.php` starts
the server with an open stdin and `tests/Pest.php` swaps it in. Remove both once the
plugin keeps stdin open.

## Consequences

- Deploy scripts must not call `optimize` or `route:cache` (see 3).
- Anyone adding a colour adds it to `tokens.css` first.
- The test database moves to MariaDB in step 3.
