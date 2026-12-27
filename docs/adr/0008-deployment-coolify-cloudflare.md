# ADR 0008: Deployment on Coolify behind Cloudflare

- Status: accepted
- Date: 20 December 2026
- Context: `docs/website-build-prompt-and-vision.md` (v1.1), delivery step 8, and the
  owner's hosting: a Contabo VPS running Coolify, with DNS at Cloudflare

The spec plans a hand-built server: nginx, PHP-FPM and Supervisor on the host, deployed
by Deployer into `releases/` and a `current` symlink. The owner already runs Coolify on
the VPS, so the site ships as a container image that Coolify builds from this
repository. This record covers that change and the choices around it. The steps are in
`docs/RUNBOOK.md`.

## 1. One image, built by Coolify

- **The `Dockerfile` builds everything the server needs**, in four stages:
  1. PHP 8.4 FPM on Debian 12, with the extensions the app uses, nginx, supervisord,
     the image optimizers and `mariadb-dump`;
  2. Composer packages, without development tools;
  3. the Vite build;
  4. the app.

  Coolify builds it on the server from the branch it tracks.
- **One container runs nginx, PHP-FPM, Horizon and the scheduler** under supervisord. This
  replaces the spec's host nginx, FPM pool and Supervisor files.
  - One container per release keeps a rolling update simple: the new release starts
    beside the old one and takes traffic once `/up` answers.
  - Separate worker containers would need their own deploy ordering, which this site's
    load does not warrant.
- **Deployer is not used.** Coolify does what the recipe did:
  - new release beside the old;
  - shared storage, through a volume at `storage/app`;
  - migrations;
  - caches;
  - workers restarted, by stopping the old container.

  `composer.json` has no `deployer/deployer`, and there is no `deploy.php`.
- **On start** the container caches configuration, events, views, the localized routes
  (`route:trans:cache`) and Filament, then runs `migrate --force --isolated`. It never
  runs `route:cache` or `optimize`, which break the localized routes (ADR 0001); a
  feature test reads the entrypoint to make sure.
- **Only `storage/app` is a volume.** It holds:
  - photos and private files;
  - the latest health results;
  - the local copy of each backup.

  In production the container stops at the start when it is not a volume (added on 27 December 2026, after the
  live site lost its photos with a release): the previous release then keeps serving, with its files.

  Compiled views and the page cache stay inside each container, so two releases running
  side by side never share compiled templates.
- **Migrations run while the previous release still serves**, so they must keep the
  running code working (add first, remove a release later). The runbook says so where
  releases are described.
- **Logs go to stderr** (`LOG_CHANNEL=stderr`), where Coolify shows them. nginx's access
  log is off: Cloudflare already has the requests, and the health check alone would add
  a line every 15 seconds.

## 2. Releases from GitHub Actions

- The spec's flow stays: `main` goes to staging and a `v*` tag goes to production.
  Coolify's own auto-deploy is turned off. `.github/workflows/deploy.yml` asks
  Coolify's API to deploy only once CI has passed.
- **Production follows a `production` branch.** The workflow first checks that the tag is
  on `main` and that CI passed on that commit, then moves the branch forward to it
  (never backwards). A rollback is done in Coolify, which keeps earlier images.
- **CI builds and boots the image** against MariaDB and Redis. A pull request that breaks
  the Dockerfile, the entrypoint or the nginx configuration fails before it reaches a
  server.
- **Dependabot** proposes weekly updates for Composer, npm, Actions and the Dockerfile's
  base images.

## 3. Cloudflare in front

- **Full (strict) TLS with a Cloudflare origin certificate** served by Coolify's proxy
  (Traefik). The certificate lasts 15 years and needs no renewal, so the spec's
  certificate-expiry health check is left out.
- **The visitor's address**:
  - Laravel trusts `X-Forwarded-*` only from private addresses, which is where Traefik
    sits on Coolify's network.
  - `UseCloudflareVisitorIp` then replaces the address with `CF-Connecting-IP`, but only
    when the request came from one of Cloudflare's published ranges (`config/sarh.php`).
  - A request sent straight to the server cannot claim another address. Rate limits on
    the quote form and the admin sign-in therefore count each visitor, not Cloudflare.
- **Rate limiting lives in Laravel**, not in nginx as the spec suggests. Behind two
  proxies nginx sees only Traefik's address, so its limits would throttle everyone
  together.

## 4. Headers and the content security policy

- `SecurityHeaders` sends:
  - `nosniff`;
  - `X-Frame-Options: SAMEORIGIN`;
  - a strict referrer policy;
  - a permissions policy that turns off camera, microphone, location, payment, USB and
    topics;
  - HSTS for a year with subdomains, over HTTPS in production.
- **The content security policy** allows only the site itself, `data:` and `blob:` images,
  the media disk's origin, and the analytics and Turnstile origins once they are set.
  - Scripts need `'unsafe-inline'` and `'unsafe-eval'`. Livewire and Alpine evaluate
    expressions written in the HTML, and Filament does too.
  - Nonces would not change that: the policy still blocks what matters, scripts and
    frames from anywhere else.
  - `SARH_CSP=report` sends it as report-only, and `off` leaves it out.
- A browser test listens for violations on every public page, the quote sheet, the
  lightbox, the admin sign-in and the admin pages. It found that Filament's default
  avatars come from ui-avatars.com, which also sends each staff name to a third party.
  The admin now draws initials as an inline SVG (`InitialsAvatarProvider`).
  Horizon's dashboard asks fonts.bunny.net for its web font; the policy blocks that, and
  the staff-only page uses the system font instead.
- **Staging** sits behind one shared password (`SARH_STAGING_PASSWORD`), with `noindex` on
  every answer, but `/up` stays open for Coolify and the uptime monitor, and so do the addresses
  Meta calls, which are signed. A browser that gave the password is remembered with a cookie for
  30 days: Chrome fetches the driver app's service worker without the password.

## 5. Watching and backups

- **`/up` answers 500 when the database or Redis cannot be reached.** Coolify keeps the
  previous release, and the uptime monitor raises the alarm.
- **spatie/laravel-health** runs every minute:
  - disk space;
  - database, Redis, cache, Horizon and the scheduler's heartbeat;
  - debug mode, environment and cached configuration;
  - the age of the newest backup on each destination.

  Results show on the admin dashboard for owner and admin, and failures are mailed at
  most hourly.
- **spatie/laravel-backup** runs nightly at 02:00 Baghdad:
  - the database dump and `storage/app/{public/media,private}` in one zip;
  - AES-256 with its own password, verified after writing;
  - copied to every disk in `BACKUP_DISKS`: Contabo Object Storage and a second
    provider (the spec's 3-2-1);
  - the spec's retention: 7 daily, 4 weekly, 6 monthly.

  Only failures are mailed.
- **"Back up now"** in the admin leaves a request in the cache that the scheduler picks
  up within a minute. A backup can outlast a web request or a queued job's time limit,
  and the scheduler runs it in the background with no limit.
- **Horizon** is at `/admin/horizon`. Like the Backups page, it needs the new
  `operations.manage` permission (owner, admin) and, for Horizon, two-factor sign-in.
- **Sentry** reports errors when `SENTRY_LARAVEL_DSN` is set, tagged with the commit
  Coolify deployed (`SOURCE_COMMIT`). Personal data stays off.

## 6. MariaDB 12.3

- **Production and CI run MariaDB 12.3**, chosen by the owner on 20 December 2026
  instead of the spec's 10.11. Community support for 10.11 ends in February 2028, about
  a year after launch; starting on 12.3, before there is any data, spares a major
  upgrade of a live database.
- **The image installs `mariadb-client` 12.3 from MariaDB's signed repository**, because
  Debian 12 ships 10.11. Backups are made with `mariadb-dump`, which should match the
  server it dumps. `MARIADB_VERSION` in the `Dockerfile` and the image of the Coolify
  database resource change together.
- **Both CI jobs test against `mariadb:12.3`.**
- **Tables keep `utf8mb4_unicode_ci`.** `config/database.php` sets it, so 12.3's new
  server default (`utf8mb4_uca1400_ai_ci`) does not change how text sorts or compares.
- **Checked before switching:**
  - all 230 feature tests passed on a 12.3 server;
  - the image ran every migration on an empty 12.3 database and served the site;
  - a backup made by the 12.3 client was restored into an empty database, with all 29
    tables matching.
- **Local development may stay on Debian's 10.11.** The app uses nothing that 12.3 adds,
  and CI on 12.3 catches any difference.

## Consequences

- The spec's `deploy.php`, nginx site, FPM pool and Supervisor files are replaced by the
  `Dockerfile` and `docker/`. The runbook covers Coolify, not a hand-built server.
- The server's own hardening (SSH keys, firewall, updates) is Coolify's and the host's,
  set up once (runbook 1.1).
- A database change that is not backward compatible needs two releases.
