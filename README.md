# Sarh Al-Ofuq website

Bilingual company website and staff admin for **Sarh Al-Ofuq General Trading, Import &
Export LLC** (شركة صرح الأفق للتجارة العامة والاستيراد والتصدير محدودة المسؤولية), Baghdad.
Arabic (RTL) at `/ar` is the default; English (LTR) is at `/en`.

The full brief, the acceptance criteria and the delivery order are in
[`docs/website-build-prompt-and-vision.md`](docs/website-build-prompt-and-vision.md).
Platform decisions are recorded in [`docs/adr/`](docs/adr/).

## Stack

Laravel 13 · PHP 8.4 · MariaDB 12.3 · Redis 7 · Livewire 4 · Alpine · Tailwind CSS 4 ·
Vite 8 · Filament 5 (admin at `/admin`) · Pest 5 with Playwright browser tests.

## Local setup

Requirements: PHP 8.4 with `bcmath intl gd/imagick mbstring pdo_mysql redis zip`,
Composer 2, Node 24, MariaDB (production and CI run 12.3; Debian's 10.11 works for
local development), Redis.

```bash
composer install
npm ci
cp .env.example .env && php artisan key:generate
```

Create a database and a user for it, then put the credentials in `.env`:

```sql
CREATE DATABASE sarh_alofuq CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'sarh'@'localhost' IDENTIFIED BY '<choose-a-password>';
GRANT ALL PRIVILEGES ON sarh_alofuq.* TO 'sarh'@'localhost';
```

```bash
# Optional: a local owner account (APP_ENV=local only)
#   SARH_SEED_OWNER_EMAIL=owner@sarh.test
#   SARH_SEED_OWNER_PASSWORD=<something>
php artisan migrate --seed
npm run build            # or: npm run dev
php artisan serve
```

Open <http://localhost:8000/ar>. Staff sign in at `/admin`. The component library is at
`/ar/_components` (staff only).

Create real staff accounts with:

```bash
php artisan sarh:staff someone@example.com --role=sales
```

Roles: `owner`, `admin`, `sales`, `editor`. Owner and admin must set up an
authenticator app on first sign-in.

## Checks

```bash
composer lint            # Pint
composer analyse         # Larastan, level 6
composer test            # Pest (feature and architecture tests)
composer test:browser    # Playwright smoke tests and screenshots (needs npm run build)
composer check           # lint + analyse + test
```

Browser tests need Chromium once: `npx playwright install chromium`. Their screenshots
land in `tests/Browser/Screenshots/` (git-ignored); each delivery step copies a set into
`docs/screenshots/`.

## Search, analytics and caching

- Search engines may index the site only where `SARH_INDEXABLE` is true. Left empty, it
  is true in production and false elsewhere; a staging server running as production sets
  `SARH_INDEXABLE=false`. Sitemaps: `/sitemap.xml`.
- Analytics stay off until `SARH_ANALYTICS_SCRIPT` and `SARH_ANALYTICS_SITE_ID` are set
  (Umami's website id, or the Plausible domain; `SARH_ANALYTICS_PROVIDER=umami|plausible`).
- Visitors get pages from the full-page cache (`config/responsecache.php`), on in
  production unless `RESPONSE_CACHE_ENABLED` says otherwise. Saving content in the admin
  empties it, and each release starts with an empty one.
- `npm run share-image` redraws the default link-preview images; `scripts/subset-fonts.sh`
  trims a replaced Arabic font (needs `pip install fonttools brotli`).
- ADR 0007 has the latest Lighthouse scores and how they were measured.

## Running the site

Production and staging run on a Contabo VPS with Coolify, behind Cloudflare. Coolify builds
the `Dockerfile`: one container with nginx, PHP-FPM, Horizon and the scheduler. Pushing to
`main` deploys staging once CI passes; a `v*` tag deploys production. Setup, releases,
rollback, backups and restores: [`docs/RUNBOOK.md`](docs/RUNBOOK.md); the reasons:
ADR 0008. Production settings: `docker/coolify.env.example`.

- Owner and admin see the server's health on the admin dashboard, the backups under
  Settings › Backups, and the job queue (Horizon) at `/admin/horizon`.
- Backups run every night at 02:00 Baghdad time to the disks in `BACKUP_DISKS`, encrypted
  with `BACKUP_ARCHIVE_PASSWORD`. Locally they go to `storage/app/backups`.
- The site sends a content security policy (`SARH_CSP=enforce|report|off`). A new
  third-party script, font or frame needs its origin added in
  `App\Http\Middleware\SecurityHeaders`.
- Build and run the image locally: `docker build -t sarh-app .`, then
  `docker run --network host --env-file <a production-like env file> sarh-app`. It
  serves on port 8080.

## Rules that keep the brand intact

- Colours live only in `resources/css/tokens.css`. A test fails if a raw hex colour
  appears anywhere else. PHP reads tokens through `App\Support\BrandTokens`.
- Every user-facing string is in `lang/ar` and `lang/en`. Arabic is written first.
- Logos come from the brand kit unchanged, through `<x-logo>`. Never stretch, recolour
  or redraw them.
- Never run `php artisan route:cache` or `php artisan optimize`: they break localized
  routes. Use `php artisan route:trans:cache` (see ADR 0001).

## Placeholders still to replace

The WhatsApp Business number, sales email, phone, commercial registration number,
social links, the real product list and photos, and the inspection partners we can
name. Set the contact values in `.env` (`SARH_*`); the WhatsApp number and the sales
email then live in the admin under Settings › Sales (the settings migration copies them
from `.env` once). Cloudflare Turnstile on the quote form stays off until `SARH_TURNSTILE_SITE_KEY`
and `SARH_TURNSTILE_SECRET` are set. Before launch, production also needs the alert address
(`SARH_OPS_EMAIL`), the two backup storages (`BACKUP_S3_*`, `BACKUP_OFFSITE_*`) and
`BACKUP_ARCHIVE_PASSWORD` (`docker/coolify.env.example`). The catalogue that `DemoCatalogueSeeder`
loads is placeholder data (its grades are published only in local development): enter the
real grades, specs and photos in the admin under Catalogue (`/admin`). The answers to the
common questions on category pages (`catalogue.faq` in `lang/ar` and `lang/en`) are
placeholders to confirm with the owner.

The pages (Content › Pages in the admin) start with a first draft of every text, marked
PLACEHOLDER in `database/seeders/PagesSeeder.php`: the owner reviews the copy, and a lawyer
the privacy policy and terms. Under Settings › Company, enter the office address, hours and
map point (the Baghdad coordinates are a placeholder), the office phone, the registration
number and social links. The home page figures and the inspection partners stay hidden
until they are entered there: only figures the company stands behind, and only partners
with a signed relationship. Upload the opening photo and film of the home page in its
Photos and General tabs. `npm run map` rebuilds the map data in `resources/data/maps/`.
