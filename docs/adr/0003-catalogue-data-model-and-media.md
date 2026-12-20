# ADR 0003: Catalogue data model, photo pipeline and admin

- Status: accepted
- Date: 20 December 2026
- Context: `docs/website-build-prompt-and-vision.md` (v1.1), delivery step 3

Step 3 adds the catalogue tables, the admin for them and the photo pipeline. This record
covers where the build differs from the spec, or where the spec leaves a choice open,
and why.

## 1. Only the catalogue tables in this step

The spec's data model also lists `quote_requests`, `quote_notes`, `settings`, `pages`
and `page_blocks`. Each arrives with the step that first reads or writes it: quotes and
settings in step 5, pages and blocks in step 6. A table with no screen and no test drifts
from the code that will use it.

Step 3 creates:

- `product_categories`
- `products` (the grades)
- `spec_definitions`
- `product_specs`
- `packing_types`
- `markets`
- `media`
- `activity_log`

The columns are as the spec lists them. Two choices the spec leaves open:

- **`packing_options` holds packing-type keys in a JSON list, not a pivot table.** The
  list is short and fixed. No packing option has attributes of its own yet. Keys
  (`drums_180kg`) stay stable when a name is translated.
- **`key_specs` holds up to three `spec_definitions` ids, in display order.**
  `Product::keySpecs()` returns the matching spec rows in that order for the cards.

Slugs are Latin and the same in both languages. A grade's slug is unique within its
category (`/products/bitumen/60-70`).

## 2. Translations

Translatable fields are JSON columns read and written by spatie/laravel-translatable.
MariaDB stores JSON as LONGTEXT with a `JSON_VALID` check (ADR 0001).

The admin edits one content language at a time. The language switcher on each page comes
from lara-zeus/spatie-translatable, the maintained successor of Filament's translatable
plugin. Arabic is the default. Two languages are kept apart:

- **Content language** is chosen per page with the switcher. It decides which translation
  a form edits.
- **Interface language** is chosen from the user menu and kept in the session
  (`SetAdminLocale`). The interface is Arabic by default.

Each record declares the fields it needs in every language (`requiredTranslations()`).
The lists show "AR ✓ / EN ✗" badges for them, so a missing English text is visible
before publishing. A record can be published with English missing. Step 4 decides what
the English pages show in that case.

The search-engine preview follows the content language being edited: its address,
site name and text direction. It does not follow the interface language.

## 3. Photo pipeline

Photos go through spatie/laravel-medialibrary. Originals and renditions are stored on a
local disk named `media` (`storage/app/public/media`), as the spec asks. For object
storage later, the disk gets the s3 driver and nothing else changes.

On upload, before any rendition is made, `PrepareUploadedImage` runs `ImageSanitizer`
(Imagick). It:

- turns the photo upright from the EXIF orientation;
- removes all metadata (GPS position, camera, comments) but keeps the colour profile;
- converts CMYK to sRGB;
- limits the longest edge to 4096 px;
- converts HEIC and other formats to JPEG (JPEG, PNG and WebP are kept);
- records the width, the height and a 24 px blurred WebP placeholder on the media row.

Then it makes renditions:

- **Sizes and formats.** Four widths (400, 800, 1600 and 2400) in AVIF (quality 52),
  WebP (76) and JPEG (80).
- **No upscaling.** A rendition is never wider than the original, so a 1200 px photo
  gives 400, 800 and 1200, and `ResponsiveImage::fromMedia()` lists the real widths.
- **Link previews.** An `og` rendition (1200 × 630) is cropped around the photo's focal
  point.
- **Queued.** Renditions run on the queue. Until they exist, `fromMedia()` falls back to
  the original.

Choices:

- **The `Media` model.** `App\Models\Media` extends Spatie's model and adds caption, alt
  text, shot type and focal point, read from custom properties. Alt text falls back to
  the caption. A photo under 2000 px wide is flagged as low resolution, as the spec asks.
- **Focal point.** It is stored as percentages and set by clicking the photo in the
  editor. Changing it regenerates only the `og` rendition.
- **Optimizers.** Renditions are already encoded at their target quality, so the
  spatie/image-optimizer step runs only a lossless jpegoptim pass on JPEGs (progressive,
  no comments or EXIF). It does not re-encode AVIF or WebP, which would only lose
  quality. The server needs `jpegoptim`; without it the pass is skipped.
- **Upload limits.** Uploads take JPEG, PNG, WebP and HEIC up to 25 MB. The type comes
  from the file's content (MIME sniffing), not its name. Laravel's `image` rule is not
  used because it rejects HEIC.
- **Spec sheets and MSDS PDFs** stay on the public `media` disk, because they are
  downloads offered on grade pages. The private disk with signed URLs that the spec asks
  for applies to trade documents (phase 2).
- **Link-preview photo.** `shareImage()` picks the grade's hero, else its first gallery
  photo, else the category's hero.

Known limit: renditions are made with GD, which drops embedded colour profiles. Wide-gamut
phone photos (Display P3) look slightly less saturated in renditions than in the
original. This can be revisited with the photo shoot.

## 4. Permissions and history

Two permissions cover the catalogue:

| Permission | Roles |
| --- | --- |
| `catalogue.view` | owner, admin, editor, sales |
| `catalogue.manage` | owner, admin, editor |

Sales can read every catalogue screen but not change it.

Catalogue records are soft-deleted. Only owner and admin can delete permanently.

spatie/laravel-activitylog records every change to the fillable fields of catalogue
models, with who made it, in the `catalogue` log. The admin screen for the log comes with
step 5.

## 5. Tests run on MariaDB

As planned in ADR 0001, the suite now runs on the `sarh_alofuq_test` MariaDB database, so
JSON columns and unique indexes behave as in production. CI starts a MariaDB 10.11
service.

Every test gets a fake `media` disk with a route that serves it, so uploads never touch
the development photos. Browser tests can still show the photos.

Photo-pipeline tests:

- build a JPEG with EXIF orientation and GPS tags byte by byte (`Tests\Support\ExifJpeg`);
- check that the GPS tags are gone, the photo is upright and every rendition has the
  right size and format.

HEIC and jpegoptim tests are skipped where the platform lacks them.
