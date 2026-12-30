# Sarh Al-Ofuq website: working notes

Spec: `docs/website-build-prompt-and-vision.md`. Decisions: `docs/adr/`. Read the spec's
section for the delivery step you are on before changing code.

## Delivery

- One branch and one pull request per delivery step (`phase1/0N-<name>`), stacked on the
  previous step. Every PR has tests and screenshots: AR and EN, mobile and desktop,
  copied to `docs/screenshots/step-0N/`.
- Update `CHANGELOG.md` (Keep a Changelog) in the same PR.
- Ask the owner only for: the WhatsApp Business number, the domain, the real product
  list and photos, and the inspection partners we can name. Everything else gets a
  clearly marked placeholder (`PLACEHOLDER` comment or `SARH_*` env value).
- The repository is public. Never commit `.env`, credentials or files from
  `sarh-alofuq-brand-kit/` other than the web assets already copied into `resources/`.

## Commands

- `composer check` runs Pint, Larastan (level 6) and Pest without browser tests.
- `composer test:browser` runs the Playwright smoke tests (`npm run build` first).
- `npm run icons` regenerates the icon sprite after adding a name to `scripts/build-icons.mjs`.

## Rules

- Database is MariaDB 12.3 in production and CI (`mariadb` driver); local 10.11 also works.
  JSON columns are LONGTEXT there. The Dockerfile's `MARIADB_VERSION` must match the
  server (backups use its `mariadb-dump`).
- Never run `route:cache` or `optimize`; use `route:trans:cache` (mcamara localization).
- Colours: only in `resources/css/tokens.css`. Use Tailwind token utilities
  (`bg-navy-900`, `text-ink-muted`, `bg-product`) or `BrandTokens::get()` in PHP. The
  architecture test rejects raw hex anywhere else.
- Strings: every user-facing string goes in `lang/ar/*.php` and `lang/en/*.php`. Write
  the Arabic first. Wrap Latin codes inside Arabic text in `<x-ltr>`.
- Direction: use logical utilities (`ms-`, `pe-`, `start-`, `end-`, `text-start`), never
  `left`/`right`, and `rtl:` only for icons that must mirror.
- Laravel 13 style: `#[Fillable]`/`#[Hidden]` on models, `#[Signature]`/`#[Description]`
  on commands.
- Feature tests on localized routes call `$this->refreshApplicationWithLocale('ar'|'en')`
  first; browser tests use explicit CSS selectors (`#id`, `[attr]`).
- Transport (ADR 0009): drivers and merchants sign in by phone, staff never do. The driver
  app (`/driver`, `resources/js/driver.js`) talks only to `/api/v1`; a new API route goes in
  `docs/api/openapi.json` too (a test compares them). Drivers' ID numbers go in
  `DriverPrivateDetail`, their photos on the private disk, and never real ones in tests.
- WhatsApp bot (ADR 0011): flows in `app/WhatsApp/Bot` only call the application's actions; the
  application never calls the bot, it dispatches events. Send only through `Messenger`. Button
  titles are at most 20 characters, list rows 24. Merchants use it too (`Merchant`, `MerchantCards`): what they
  see is ADR 0016. Tests use `openWhatsAppBot()`.
- Accounts from the bot (ADR 0021): a code is given in the chat only through `SignInCode`, and always `asPrivate()`. What a
  client types as company or name is not kept in the chat's log. Tests read a code with `chatCode()`.
- Welcome and language of the bot (ADR 0022): selling comes first; `Chat::mayBeDriver()` says who is offered to register. The language is
  `Language::of()`, never the account's alone. Bot texts are professional Arabic, not dialect. Tests use `welcomeText()`.
- Languages of buyers (ADR 0023): `Language::ALL`. Only `lang/ar` and `lang/en` are complete; the others hold what a buyer reads in the bot, all with
  the same keys as `lang/zh`. A new text for buyers goes in all of them. `app()->getLocale()` is English meanwhile; `Language::spoken()` is what they read.
- Kurdish in the bot (ADR 0034): `lang/ckb` also holds the welcome of Iraq; what it lacks is said in Arabic, and drivers get `Language::ofDrivers()`. Which ten languages a list shows is `Language::offered()`.
- Products in the bot (ADR 0024): what of `ProductFamily` is offered is `ProductFamily::sold()` (Settings › Sales), whatever the catalogue has; ask it, never `cases()`, for anything a client or driver sees. Bitumen is only 60/70, under
  the names in `BitumenGrade`: what a client asks for, never a promise. Whether a driver carries a product is `Driver::canCarry()`.
- Numbers and ways back in the bot (ADR 0027): every request, from the bot or the website, is numbered by `References::offer()` in the format of the company's register; only spam and requests of before have `QR-`. A new question
  in the bot has `Navigation::back()` and `Navigation::home()`, a new step of a request goes in `Quote::STEPS`, and sales is offered by `Chat::isOfferedSales()`.
- Prices for requests (ADR 0035): only `SendOffer` writes a `QuoteOffer`, never edited: a new price is a revision (`-R1`). Its text is `OfferMessage::text()`, kept in `body` as the client read it.
  `quote.offer` and `quote.payment` are in all of `Language::ALL`. The bot tells it through `TellClientOfOffer`; a request in the chat is `MerchantCards::request()`, found with `Merchant::quote()`.
- What clients type in the bot: an amount is read only by `Support\Tons` and a packing by `Bot\PackingWords`. What is not clear is asked again, never guessed.
- Product cards and contacts (ADR 0025): a card is a published `ProductCategory`; what is chosen on it is a `Catalogue\Choice`, never a promise. Only `KeepContact`
  writes a contact. Where a request goes on is `WhatsAppChannel::quotesGoToBot()`. Except for the line `inspection` on a card, nothing that names a laboratory report, its client or cargo goes on the site
  or in the repository. Reports are issued for every new contract, never promise one for every shipment.
- Phones first (ADR 0026): check a public page at 320, 390 and 820 wide. The main buttons of a page stand in `.actions` with `data-page-actions`, so `x-thumb-bar` steps aside;
  a page with a quotation button of its own passes `:bar="false"`. Fields are never under 16px on phones. `tablet:` is 720px, `short:` a phone held sideways.
- Phone numbers on the website are typed only in `x-phone-input` (ADR 0025): never build another. Countries and codes come from `DialCodes`, flags from `npm run flags`.
- The request form of who is signed in starts with `KnownDetails::of()` (ADR 0025): only their own account, never looked up by a number. A form loaded later into a page has `x-fresh-page`.
- Loads and trips (ADR 0012): only the actions in `app/Loads` and `app/Shipments` change a load, a
  place or a shipment. They take an `Origin`, refuse with `Refused` (a reason in `Refusal` plus a
  text in `lang/*/refusals.php`), lock load → place → shipment in that order, and dispatch their
  events after the commit. Under a load's lock read places without `lockForUpdate`: locking a row that does not
  exist yet makes others deadlock. In the admin wrap them in `Attempt::run()`.
- Orders and contracts (ADR 0028): only `RunOrder` confirms, completes, reopens or cancels an order; its loads are locked before it. No truck goes out for an order that is not open
  (`OrderStatus::isOpen()`). `ContractNumber` says whether a contract's number fits its offer and client, and `Order::leftKg()` how much is still to be sent. More trucks than needed are a warning, never a refusal.
- بوجر (ADR 0013): only the actions in `app/Certificates` write a certificate, and it is locked after
  the shipment. New headings in manufacturers' files go in `Sheet\Columns`. Tests make one with
  `giveCertificate($trip)`.
- القبان (ADR 0019): only `RecordWeighSlip` writes a weigh slip, and a person confirms every weight. What was loaded is
  always `Shipment::loadedKg()`, never the certificate's `net_kg`.
- Delivery and pay (ADR 0014): `ConfirmDelivery` ends a shipment's delivery, and only `app/Shipments/Pay`
  touches money: strings and bcmath through `Support\Money`, never floats, and a payment is voided, never
  edited or deleted. Merchants never see fees: show them an allowlist of event types.
- News and offline (ADR 0015): tell a driver something only through `DriverNews::tell()` from the listener
  `TellDriverInApp`, without amounts or customers' names. A step or photo in the driver app goes through
  `act()` and the outbox, never straight to the API. Browser tests use `phoneOffline()` and `phoneOnline()`.
- Company accounts (ADR 0016): pages in `app/Livewire/Account` extend `CompanyPage`, which asks
  `Partners::find()` on every request. They call the same actions with `Source::Company`; words for a company
  about its driver are in `refusals.company`. Tests sign someone in with `asPartner($company)`.
- Loyalty (ADR 0017): points are lines in `loyalty_entries`, written only by the actions in `app/Loyalty`, never edited;
  the balance is `Points::of()`. Never reward speed or hours. Amounts are in `LoyaltySettings`, read through `Program`.
  Tests use `loyaltyProgram()` and `pastTrips()`.
- Customs (ADR 0018): only the actions in `app/Customs` change a `CustomsClearance` or its papers, with the shipment locked first.
  What to declare comes from `Declaration::of()`, the papers from `Pack`; nothing is copied. A broker uses `Pack::forBroker()`
  and never sees `usual_usd`. Trips and customs meet only in `FollowCustoms`. Tests use `borderTrip()`, `customsFile()`, `broker()`.
- Reading papers (ADR 0010): `reader/` is Python with Pydantic, started once per photo by the
  queue, through OpenRouter. A form without a doubt fills an empty file at once (`DriverPapers::fill()`); staff confirm others with
  `confirmByStaff()`. Its rows and `DriverProfile`'s rules must stay the same. Run its tests with
  `python -m pytest` in `reader/` (setup in `reader/README.md`); PHP tests use `fakePaperReader()`.
- A contract has one factory (ADR 0029): `orders.loading_site_id`, kept the same by `ContractFactory`; only it decides where an order is loaded.
- Drivers for the factory (ADR 0029): the whole form leaves the system only through `DriverSheet::download()`, which logs every driver in it. A factory gets
  what `Yard::coming()` says: its own sites, not loaded yet. A new row of the paper form goes in `DriverSheet::FORM` too.
- Registration and Google (ADR 0031): only `RegisterCompany` and `ApproveCompany` make and open a company that registers itself; a new kind of account is a case of `AccountKind`.
  A number typed after Google is `given_phone_e164`, never `phone_e164`, and opens nothing until `KeepPhone` had it confirmed. Find a company by its number with `Organization::withContact()`.
- Addresses of accounts (ADR 0032): no database id in an address that clients open. A company stands there as `Organization::$code` (random, then `OrganizationType::letter()`),
  a customs file or paper as `public_id`; pass the model to `route()`. The code is no key: `Partners::byCode()` asks who is signed in. New account pages go in `AddressesTest`.
- البرقية (ADR 0030): only the actions in `app/Permits` write a `PermitList` or its names, and `Permits` alone says who may load where: `Eligibility`, `StartShipment` and `LoadBoard` ask it.
  One list is one trader, one `Axis`, one factory, for a month. When `Order::bringsTrucks()`, there is no fee and no points. New headings in traders' files go in `FormColumns`.
- Uploaded files (ADR 0008): `storage/app` must be a volume, or production does not start (`StorageVolume`). A new place that stores files goes in `MissingFiles` too, by kind and number, never names.
- A grade's standard on a page is `x-market-names` or `Product::standards()` (ADR 0025), from the choices of its card. Only the table of specifications names the one standard its values come from.
