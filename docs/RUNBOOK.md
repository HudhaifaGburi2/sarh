# Runbook: running sarhalofuq.com

How the site is hosted, released, watched, backed up and restored. The decisions behind it
are in [ADR 0008](adr/0008-deployment-coolify-cloudflare.md).

```
Visitor ─HTTPS─▶ Cloudflare (DNS, CDN, WAF) ─HTTPS, origin certificate─▶ Contabo VPS
                                                     Coolify's proxy (Traefik)
                                                                │
                                   ┌────────────────────────────┴───────────┐
                                   │ app container (this repository's Dockerfile)
                                   │   nginx :8080 → PHP-FPM 8.4             │
                                   │   Horizon (queue)  ·  scheduler         │
                                   │   volume: /var/www/html/storage/app     │
                                   └──────────┬───────────────────┬──────────┘
                                       MariaDB 12.3            Redis 7
                                     (Coolify resource)   (Coolify resource)
```

Everything runs from one image. The volume holds what must outlive a release: photos and
documents (`storage/app/public/media`, `storage/app/private`), the latest health results and
the local copy of each backup. The database and Redis are their own Coolify resources.

Placeholders are shown as `<domain>` (sarhalofuq.com until the owner confirms it) and
`<server-ip>`.

## 1. First setup

### 1.1 The server

A Contabo Cloud VPS 20 or larger, in the EU (Germany), with Coolify installed by its own
script. Keep SSH to keys only. Once the Coolify dashboard has its own domain (step 1.5),
the only ports that need to be open are 22, 80 and 443.

### 1.2 Database and Redis

In Coolify, create a project "Sarh Al-Ofuq" with the environments `production` and
`staging`. In `production`:

1. **+ New › MariaDB**. Image `mariadb:12.3`. This is the same version as `MARIADB_VERSION`
   in the `Dockerfile`, whose `mariadb-dump` makes the backups; change both together.
   Database `sarh_alofuq`, user `sarh`, a long random password. Leave **Make it publicly available** off. Start it.
2. **+ New › Redis**. Image `redis:7-alpine`, a password, not public. Start it.
3. Note each resource's internal host name (on its page, **Internal URL**): the app
   reaches them by those names on Coolify's network.
4. In `staging`: a MariaDB and a Redis of its own, the same way, with other passwords. Never give
   the test site production's database.
5. Production's MariaDB › **Backups › + Add**: daily, to the S3 storage added under **S3 Storages**
   (Contabo Object Storage). This is a second, database-only copy beside the app's own
   backups (section 4).

### 1.3 The app

**+ New › Public Repository** (or the GitHub App, for webhooks), this repository:

| Setting | Production | Staging |
| --- | --- | --- |
| Branch | `production` | `main` |
| Build pack | Dockerfile | Dockerfile |
| Domains | `https://<domain>` | `https://staging.<domain>` |
| Ports Exposes | `8080` | `8080` |
| Ports Mappings | empty | empty |

- The `production` branch is created by the first release (section 2.2). Before that, run
  `git push origin main:production` once.
- **Persistent Storage › + Add › Volume Mount**. Name `sarh-storage`, destination path
  `/var/www/html/storage/app`. Staging gets its own volume. **Before the first deploy**: without it every
  release starts with an empty folder and the uploaded files are gone, as happened on 27 December 2026. In
  production the container now refuses to start without it, so the running release stays, and the admin
  shows a notice on every page.
- **Advanced**: turn **Auto Deploy** off (GitHub Actions starts deploys once CI passes).
  Set the **Stop Grace Period** to 60 seconds, so a running job can finish.
- **Healthcheck**: leave Coolify's own check off. The image checks `/up` every 15
  seconds; a new release only takes traffic once it answers.
- Leave **Ports Mappings** and a custom container name empty: either stops rolling
  updates, and the old release keeps serving until the new one is healthy.

### 1.4 Environment variables

Open **Environment Variables › Developer view** and paste
[`docker/coolify.env.example`](../docker/coolify.env.example). Fill every empty value:
host names and passwords from step 1.2, a new `APP_KEY`, the mail provider, the backup
storage and Sentry. Keep each variable runtime only; nothing is needed at build time.

The test site takes [`docker/coolify.staging.env.example`](../docker/coolify.staging.env.example)
instead: six values to fill, and everything can be tried without WhatsApp or a mail provider.
Its `APP_ENV` is `staging`: with `production` there is no test chat and no code in the log.
For a sample catalogue, run `php artisan db:seed --force` once in its Terminal, never in production.

`APP_KEY` must never change once set. Keep a copy in the password manager, beside
`BACKUP_ARCHIVE_PASSWORD`: without them a backup cannot be opened.

### 1.5 Cloudflare

1. **DNS**: `A @ → <server-ip>` and `A www → <server-ip>`, both proxied (orange cloud).
   For staging add `A staging`, and for Coolify's dashboard something like `A coolify`.
   Give the dashboard that domain in Coolify › Settings.
2. **SSL/TLS › Overview**: **Full (strict)**. Flexible causes a redirect loop.
3. **SSL/TLS › Edge Certificates**: **Always Use HTTPS** on, minimum TLS 1.2. The site
   sends its own HSTS header, with `includeSubDomains`, so every subdomain must work
   over HTTPS.
4. **SSL/TLS › Origin Server › Create Certificate**: RSA 2048, hostnames `<domain>` and
   `*.<domain>`, 15 years, PEM. On the server, save the two parts as
   `/data/coolify/proxy/certs/sarh-origin.cert` and `/data/coolify/proxy/certs/sarh-origin.key`.
5. In Coolify, **Servers › (the server) › Proxy › Dynamic Configurations › Add**, named
   `sarh-origin.yaml`:

   ```yaml
   tls:
     certificates:
       - certFile: /traefik/certs/sarh-origin.cert
         keyFile: /traefik/certs/sarh-origin.key
   ```

   Check it from any machine:
   `curl -sv --resolve <domain>:443:<server-ip> https://<domain>/up -o /dev/null 2>&1 | grep issuer`
   should name CloudFlare as the issuer.
6. **Rules › Redirect Rules**: `www.<domain>/*` → `https://<domain>/${1}`, 301.
7. Turn off whatever injects scripts the content security policy blocks:
   - **Speed › Rocket Loader**;
   - **Scrape Shield › Email Address Obfuscation**;
   - **Web Analytics › automatic setup**. The site has its own cookieless analytics.
8. Workers & Pages: the "Workers Builds: sarh" check on pull requests comes from a Workers
   project linked to this repository. The site is not a Worker. In **Workers & Pages ›
   sarh › Settings › Builds**, disconnect the repository, or delete the project.

### 1.6 First deploy and the first account

Press **Deploy** in Coolify. Then, in the app's **Terminal**:

```sh
su -s /bin/sh -c "php artisan sarh:staff owner@<domain> --role=owner --name='…'" www-data
```

It asks for a password (12+ characters). At the first sign-in at `/admin`, the owner sets
up two-factor sign-in with an authenticator app. Owner and admin cannot skip it.

The same command, for an account that exists:

- `… sarh:staff <e-mail> --role=sales`: another role;
- `… sarh:staff <e-mail> --reset`: a new password and a new authenticator app, for someone who lost either;
- `… sarh:staff <e-mail> --remove`: someone who left. They are out at their next click, and what they did stays recorded.

### 1.7 Deploying from GitHub

1. Coolify › **Settings › Advanced**: allow API access. **Keys & Tokens › API tokens**:
   create a token with only the `deploy` permission.
2. GitHub › repository › **Settings › Secrets and variables › Actions**:
   - variables: `COOLIFY_URL` (the dashboard address), `COOLIFY_STAGING_UUID`,
     `COOLIFY_PRODUCTION_UUID`. Each UUID is in the app's address in Coolify and on its
     **Webhooks** page.
   - secret: `COOLIFY_TOKEN`.
3. Optional: **Settings › Environments › production › Required reviewers**, so a release
   waits for a second person.

Until these are set, the Deploy workflow notes that it has nothing to deploy to and stops.

### 1.8 Outside checks

- An uptime monitor (UptimeRobot or Better Stack) on `https://<domain>/up`, every minute.
  `/up` answers 500 when the database or Redis cannot be reached.
- Sentry: a Laravel project; its DSN goes in `SENTRY_LARAVEL_DSN`.
- securityheaders.com on `https://<domain>`: A or better.

### 1.9 Switching on phone sign-in, the driver app and merchant accounts

Staff can add drivers, companies and sites in Admin › Transport from the first release. The
driver app and "My requests" need WhatsApp first:

**Without the template (ADR 0021), which works before Meta has verified the company:** with the bot answering (1.11),
type the bot's own number in Admin › Settings › WhatsApp bot. In Coolify set `SARH_OTP_CHANNEL=chat`,
`SARH_FEATURE_DRIVER_APP=true` and `SARH_FEATURE_CLIENT_PORTAL=true`, and restart. The pages then open the bot's
chat, and the bot answers with the code. It also gives a code by itself to a driver who has sent their papers and
to a client who has asked for a price. Meta's rule for codes in ordinary messages is not clear (ADR 0021), so
change to the template below once the company is verified.

**With the template:**

1. Connect the number: steps 1 to 6 of 1.11. The bot and the codes use the same number and token.
2. `php artisan whatsapp:templates` also sends the template of the code, `sign_in_code` (category
   Authentication, "copy code" button, 5 minutes, Arabic and plain English). Meta is reported to refuse
   this one until the company is verified, and perhaps until the account may start 2,000 chats a day.
   The bot does not need it. `php artisan whatsapp:check` shows when both languages are approved.
3. Only then, on staging: `SARH_OTP_CHANNEL=whatsapp`, `SARH_FEATURE_DRIVER_APP=true` and
   `SARH_FEATURE_CLIENT_PORTAL=true`. Redeploy, and sign in at `/driver` with a real phone. Install
   the app on one Android phone and one iPhone. Codes are never free, so Billing Hub needs a card.
4. Do the same in production. To stop, set the switches back to `false`: the pages answer 404
   and nothing is deleted.

Without a token, `/driver` says that registration is not open yet. For development and on the test
site, `SARH_OTP_CHANNEL=log` writes the codes to the log: `storage/logs`, or the app's **Logs** in
Coolify (search "Sign-in code"). It never works in production.

The ID numbers of drivers are encrypted with `APP_KEY`. Losing the key loses them; keep it with
the backup password.

### 1.10 Reading the paper form from a photo

Without a key, drivers photograph the form and type its rows. To have it read (ADR 0010):

1. Create an API key for this use only, with a monthly credit limit, at https://openrouter.ai/settings/keys,
   and add credit at https://openrouter.ai/settings/credits.
2. In Coolify, set `SARH_READING_API_KEY` to it as a secret on staging, with `SARH_READING_PROVIDER=openrouter`
   and `SARH_READING_MODEL` empty (`google/gemini-3.8-flash`), and restart. For a photo that came before the key,
   open the driver in Admin › Transport › Drivers and press "Read the photo again".
3. On staging, register with ten real forms and compare every row with the paper. Delete those
   drivers afterwards in Admin › Transport.
4. Do the same in production.

What to know:

- The photos of the form and the licence go to the provider, outside Iraq. The driver agrees on
  the screen first. Through OpenRouter only hosts that keep no data are used; a model in `SARH_READING_MODEL`
  that has none answers "model not available (404)".
- `SARH_READING_PER_DAY` (300) stops the cost from running away. A driver can send ten a day.
- When forms stop being read, the driver's page says why. Then look at the queue `papers` in Horizon. Test the reader in the container:
  `cd reader && /opt/reader/bin/python -m sarh_reader --check`.

### 1.11 Switching on the drivers' WhatsApp bot

First try it without WhatsApp: on staging, with the settings of 1.4, open Admin › Transport ›
Try the bot. It runs the same code as the real chat and sends nothing. It needs
`SARH_FEATURE_WHATSAPP_BOT=true`, `SARH_WHATSAPP_GATEWAY=simulator` and an `APP_ENV` other than
`production`.

With WhatsApp, in this order. Commands run in the app's Terminal in Coolify. `php artisan whatsapp:check`
can be run at any moment: it changes nothing, and says what is ready and what comes next.

1. Meta app with the use case "Connect with customers through WhatsApp", in the company's business
   portfolio. Start the verification of the company the same day: the bot can answer without it, but codes
   (1.9) and more than 250 people a day outside open chats need it. Add a payment card in Billing Hub.
2. WhatsApp Manager › Phone numbers › Add: the display name, then the number, then the code that
   comes by SMS or call. The number must not be in use on WhatsApp or in the WhatsApp Business app,
   and is not the sales number. PLACEHOLDER until the owner gives it.
3. Business settings › System users: add one with the role Admin. Assign to it the app (Manage app) and the
   WhatsApp account (full control). Generate a token for the app, without expiry, with
   `business_management`, `whatsapp_business_management` and `whatsapp_business_messaging`.
4. In Coolify, set `SARH_WHATSAPP_PHONE_NUMBER_ID`, `SARH_WHATSAPP_BUSINESS_ACCOUNT_ID` (both in the app ›
   WhatsApp › API setup), and as secrets `SARH_WHATSAPP_API_TOKEN`, `SARH_WHATSAPP_APP_SECRET` (App settings ›
   Basic) and `SARH_WHATSAPP_VERIFY_TOKEN` (any long random text). Set `SARH_FEATURE_WHATSAPP_BOT=true`
   and empty `SARH_WHATSAPP_GATEWAY`. `SARH_OTP_CHANNEL` is explained in 1.9. Redeploy.
   This comes before step 6: while the switch is off, Meta's check of the address gets 404.
5. `php artisan whatsapp:register` opens the number for sending, which no screen does. It asks for six
   digits: choose them, or type the PIN the number already has. Keep them with the passwords. Meta allows
   ten tries in 72 hours.
6. Meta app › WhatsApp › Configuration: callback URL `https://<domain>/webhooks/whatsapp`, the same verify
   token, and subscribe to the field `messages`. Then `php artisan whatsapp:connect`: it subscribes our
   account, and points it at the server it runs on.
7. App settings › Basic: icon, category, contact e-mail, privacy policy and data deletion URL (both
   `https://sarhalofuq.com/en/legal/privacy`), terms `https://sarhalofuq.com/en/legal/terms`. Then
   Publish. Until then Meta delivers only from people who have a role in the app. Staging's own pages ask
   for a password, so give the addresses of the live site.
8. Admin › Settings › WhatsApp bot: the number drivers reach when they ask for a person
   (PLACEHOLDER until the owner gives it; the sales number is used while it is empty), and the bot's own
   number: the link in the drivers' group opens it. Until it is typed the link opens the driver app.
9. From a real phone: write to the number, tap a button, open a list, ask for a person, send a photo of a real
   form, and approve the driver in Admin.
10. `php artisan whatsapp:templates` sends the templates for approval in Arabic and English (`--show` only
    prints them). Meta takes up to a day. The bot answers without them; they are for news after a
    day of silence.

If the number is not ready, Meta's free test number (app › WhatsApp › API setup) can take its place in
steps 4 to 9: it needs no card and no registration, but writes only to five phones that are listed there.

What to know:

- If Cloudflare's bot protection is on, make a WAF rule that skips it for the path `/webhooks/whatsapp`: Meta's
  deliveries come from machines, and our signature check protects the address.
- One number delivers to one server: the last one where `whatsapp:connect` ran. The command asks before it takes
  the messages from another server. Moving the bot from the test site to the live site: 1.19.
- Admin › Transport › WhatsApp chats shows who asked for a person and what the month cost. The cost
  is an estimate from `config/sarh.php` (`whatsapp.prices`); Meta's invoice decides.
- When the bot is silent, run `php artisan whatsapp:check` first. Then look at the queue `whatsapp` in Horizon and at `error` in
  `message_log`. The health check "WhatsApp" warns when messages wait or fail. `Meta: 131047`
  means the 24 hours had passed, `190` in an error that the token expired.
- `whatsapp:loads` (every five minutes) tells single drivers of a load that still has places, and
  `whatsapp:remind` (17:00) those who load tomorrow, or whose بوجر or receipt is missing since the
  day before. The first can be switched off, and limited,
  in Admin › Settings › WhatsApp bot.
- Each phone gets 40 answers in ten minutes, five price requests a day and five codes an hour. All chats together get
  3,000 answers an hour (`SARH_WHATSAPP_PER_HOUR`). Above that the bot is silent for everyone until the hour is
  over, and the error log says so once.
- Prices (ADR 0035): Admin › Sales › Quotation requests › a request › "Send the price". The bot sends it while the client's chat is open. After
  24 hours of silence it needs the approved template `client_offer_ready`: run `php artisan whatsapp:templates` once after the update that
  brought it. Until Meta approves, such a price shows "Not delivered" on the request: send it with "Open WhatsApp" beside it.
- Merchants use the same number. They are told when a truck leaves, arrives and is delivered, which can be
  switched off in Admin › Settings › WhatsApp bot.
- A changed or new template needs an approval: run `php artisan whatsapp:templates` after an update. To stop, set the switch to `false`: Meta's
  deliveries get 404 and nothing is deleted.

### 1.12 Announcing loads

Staff can do all of this before the driver app is on; drivers see it once it is (1.9).

1. Admin › Transport › Sites: the loading place and the customer's place, with the contact's phone
   and the position on the map. The driver gets both with the trip.
2. Admin › Transport › Loads › New: product, route, trucks, pay, dates. Save, check, then
   "Announce", or give a time and it opens by itself.
3. "Share" opens WhatsApp with the text for the drivers' group. The pay is not in it.
4. Follow the drivers on the load's page and the trips in Shipments. "Loaded" comes with the بوجر
   (1.13). When a truck is delivered, set it there.

What to know:

- `php artisan loads:tick` runs every minute (in the scheduler): it opens and closes loads on time
  and passes on places nobody answered for. If offers stay past their time, the scheduler is not
  running.
- A driver does not see a load: check the product and countries in their file, "available", the
  dates of their papers, and who the load is for.
- The times (30 minutes, 24 hours, 48 hours) are in Admin › Settings › Loads and trips.

### 1.13 بوجر and the manufacturers' Excel files

The slip of the factory's scale (القبان) is on the shipment's page under its own heading: compare it with the
photo and press "Confirm the weight". Those that wait are in Shipments, tab "To weigh" (ADR 0019).

Before the first truck: Admin › Transport › Sites, set the type of each loading place. A
"manufacturer" gives a بوجر, a port or a store does not. In Admin › Products, enter the density
range of the liquid products, or weight and litres are not compared.

Each day:

1. Admin › Transport › Loading certificates › "Download a sheet for a site": every truck that waits
   there. Send it to the manufacturer. They fill in the tinted columns.
2. "Upload a returned sheet". The next page says what became of each row. Rows in green are
   done. The same file can be uploaded again after a correction.
3. The number beside Loading certificates in the menu is how many wait for a person. Open one: what the
   manufacturer wrote stands beside what was read from the driver's photo, and above it what does not
   fit. Then confirm it, review it to correct a value, or void it when it belongs to another truck.

What to know:

- Without `SARH_READING_API_KEY` the photos still arrive. Each waits for a person who types it in.
- `php artisan trips:tick` runs every 5 minutes (in the scheduler): it hands a photo whose reading was
  lost to a person.
- How far the weight may be off (15%) is in Admin › Settings › Loads and trips.
- Try the first file of each manufacturer on staging. If a column is not recognised it shows under
  "Other columns in the manufacturer's file" on the shipment: tell the developer its heading (`Columns::ALSO`).

### 1.14 Deliveries and paying drivers

Each day, in Admin › Transport › Shipments, the tabs show what waits:

- **Delivery to confirm**: open the shipment, look at the photo of the receipt, and enter the received
  weight and the seals. If the receipt came another way, add its photo there. A shortage above the limit
  is shown in red.
- **Pay due**: "Record a payment" for each payment, also for an advance. A wrong one is voided with a
  reason, then written again. If the fee was agreed anew, change it with a reason.
- **Ready to close**: delivered, confirmed and with a بوجر. Close it with "Update status".

Admin › Transport › Driver payments lists every payment, with a total for each currency.

What to know:

- The driver sees their pay in the app under "My pay". For a truck of a cargo company the pay goes to the company.
- "Record a payment" shows how the driver wants to be paid and the number to copy. If it says the driver changed it
  lately, call them first, on the number you know. Only those who may see private details see the whole number.
- "Last seen" is where the phone was at the driver's last step, or the last time the app was open. It is
  not live. If it is empty, the driver did not allow it.
- `php artisan trips:forget` runs each night and deletes places 90 days after the delivery.
- The shortage limit (0.5%) is in Admin › Settings › Loads and trips.

### 1.15 Notifications on drivers' phones, and late trucks

Notifications are off until the server has a key pair. Make it once, on any computer with the code:

```
php artisan webpush:vapid --show
```

Put both values in Coolify as `VAPID_PUBLIC_KEY` and `VAPID_PRIVATE_KEY` and deploy. Keep them: with a new pair
every driver's phone stays silent until they open the app again. Staging needs a pair of its own.

- The driver is asked in the app and says yes twice, to us and to the phone. On an iPhone the app must be
  on the home screen first.
- To try it: sign in to the app on your own phone as a test driver, allow notifications, and give that
  driver a trip in the admin.
- `php artisan drivers:remind` runs each morning at 09:15 and tells drivers whose papers end within 30, 14 or
  3 days.

Late trucks: Admin › Transport › Shipments › **Late**, and a bell for each new one. After you called the
driver, write a note on the shipment: it leaves the list for a day. How long a truck may be silent
(24 hours) is in Admin › Settings › Loads and trips.

Admin › Transport › Truck map shows where each truck was last seen. Its pictures come from OpenStreetMap
(`SARH_MAP_TILES`). If they do not load, the borders and the trucks still show.

### 1.16 Accounts for merchants, cargo companies and manufacturers

They sign in at `/account` with their phone and a WhatsApp code, once step 1.9 is done
(`SARH_FEATURE_CLIENT_PORTAL=true`).

- **Merchants** who sent a quotation request have an account already: the page finds them by the phone in
  the request. Their orders appear once you make an order for that company in Admin › Transport › Orders.
- **Cargo companies and manufacturers**: Admin › Transport › Companies › the company › **Add a person** with
  the name and phone, then **Send the invitation on WhatsApp**. The company must be approved, and a manufacturer
  needs a loading site. A cargo company sees the drivers whose file names that company.
- To take someone out, press **Remove** on the same page. To stop a whole company, set it to suspended.
- **Expected arrival** on a shipment is what the merchant sees. Empty, the page works it out from the last trips
  on the same road, and says nothing until there are three.

The office gets a bell when a merchant confirms a delivery, in red when weight or seals are not right.

**The drivers' file for the security permit.** A factory with an account finds each order with its drivers under "Orders and
drivers" and downloads the Excel file itself. For one without an account, open the order (or the load) in the admin and
press **Drivers' file for the factory**. Check the company's name and the rows marked as missing first. The file holds ID
numbers and names of family members: send it to that factory only. Admin › Transport › Drivers does the same for ticked drivers.

**Permit lists (البرقيات).** Admin › Transport › Permit lists › **New**: the trader (empty for our own drivers), the factory, the
route, and the trader's Excel file. Look at the column "What is missing", correct or remove those rows, then **Send to the
factory**. The factory submits the names and presses **The permit was given** on its page, or you do it in the admin. The list
is then valid for a month; **New list with the same names** prepares the next one.

- Turn on **Loading only with a security permit** on a factory (Admin › Transport › Places) only when the lists of its current
  drivers are valid. From that moment nobody else can take a load there, not even when our staff add them.
- For a trader who sends their own trucks, choose **Who sends the trucks: the trader** on the order before announcing its load.

### 1.17 The drivers' loyalty program

It is closed until you open it, but points are counted from the first closed trip, so nobody loses any.

1. Admin › Driver loyalty › **Rewards**: add what drivers can choose, with the points and what it costs us. A reward with
   a stock disappears when it runs out.
2. Admin › Driver loyalty › **Loyalty program**: check the points, the levels and what a point is worth, and enter this
   year's **Eid days**. Do that every year: they are not calculated.
3. Switch on **The program is open to drivers**. They see their points on the first page of the app.

Requests come with a bell to Admin › Driver loyalty › **Reward requests**. Approve, then press **Handed over** when the
driver has it. Refusing asks for a reason, which the driver reads, and gives the points back. To put a mistake right, open
the driver › Points › **Correct the points**.

New loads open first to the higher levels once the program is open. For one urgent load, switch that off in its form.
A driver who cancels late or does not come three times in 90 days loses this until the time has passed (both numbers are in
the same settings). Had they a good reason? Open the load › Drivers › **Accept the excuse**, and it no longer counts.
`php artisan loyalty:count` runs every night for trips that were closed while the queue was down.

### 1.18 Customs clearance

1. Admin › Transport › **Sites**: add each crossing with the kind "Border crossing".
2. Admin › Transport › **Companies**: add the broker with the kind "Customs broker" and its licence number, then invite
   the people who sign in for it. Leave this out if our own staff clear the trucks.
3. Admin › Settings › **Customs clearance**: check the list of papers with the broker, choose the broker for new files,
   and write what clearing a truck cost before. Without that number no saving is shown.
4. Admin › Catalogue › Products: write the **customs tariff code** of each product, as the broker gives it.

Choose the border in a load or a shipment. The customs file then opens by itself when a driver takes the trip, and shows
under Admin › Transport › **Customs clearance** with the papers that are missing. **Ask the driver for papers** tells the
driver in the app which photos to take. **Tell the broker on WhatsApp** opens WhatsApp with the message written.

The broker (or our staff) presses **Declared**, **Customs ask for something**, **Rejected** or **Cleared**. When the
truck is at the border and its file is cleared, the driver is told that the road is open. Write the cost when it is
cleared, or later under **Change broker and cost**.

If a truck changes its crossing, open a file at the new one on the shipment's page and press **Cancel this file** on the old
one; otherwise the old file stays open and its broker keeps seeing the driver's papers.

A broker sees the driver's papers until the file is cleared or cancelled. Who opened them is in the activity log (`customs`).

### 1.19 Moving the bot from the test site to the live site

The number has one bot. The order matters: clients of the live site must never reach the test site, and the
website's button opens the bot only when the bot's number is typed in the live Admin (step 6).

1. **Release** (section 2.2) with `SARH_FEATURE_WHATSAPP_BOT` still off. Press **Back up now** first. Check the home
   page, the products and the admin. Clients notice nothing of the bot yet.
2. **Live Admin › Settings › Sales**: the WhatsApp number must be the sales team's, not the bot's.
   **Settings › Sales**, "Last serial used in each country": the last serials of the register of offers, and of the test site if real
   clients asked for a quotation there. The bot numbers its requests after them (ADR 0027).
   **Settings › WhatsApp bot**: the number of the person who answers drivers. Leave the bot's own number **empty** for now.
3. **Coolify › the live app › Environment Variables**, runtime only: copy the five `SARH_WHATSAPP_*` values of 1.11 step 4
   from the test site (the same number, account, token and secret), leave `SARH_WHATSAPP_GATEWAY` empty, and set
   `SARH_FEATURE_WHATSAPP_BOT=true`, `SARH_OTP_CHANNEL=chat`, `SARH_FEATURE_DRIVER_APP=true` and
   `SARH_FEATURE_CLIENT_PORTAL=true`. Restart. `APP_KEY`, the database and Redis stay the live site's own.
   `SARH_READING_API_KEY` can follow once ten real forms were read well on the test site (1.10): without it, drivers type.
4. In the live app's Terminal run `php artisan whatsapp:check`. Only the deliveries, the bot's number and
   perhaps templates may be open. Then `php artisan whatsapp:connect`; if it names the test site, answer yes. From this moment the live site
   answers. Nothing needs to change in Meta, because this address goes before the one in the Meta app.
5. Write to the bot from a phone: a greeting, a price request to the end, "code". See the chat in Admin › Transport ›
   WhatsApp chats and the request in Quotes.
6. Live Admin › Settings › WhatsApp bot: type the bot's own number. Now the website, the sign-in pages and
   the drivers' group open the bot. Then `php artisan whatsapp:templates`, if the templates are not sent yet.
7. On the **test site**: `SARH_WHATSAPP_GATEWAY=simulator` and `SARH_OTP_CHANNEL=log`, and restart. Otherwise it could still send
   its own reminders from the real number. Do not run `whatsapp:connect` there.

What to know:

- Chats, drivers and requests of the test site stay there. Whoever tried the bot starts again on the live one.
- **To stop the bot quickly**: empty the bot's own number in the live Admin. The website goes back to the sales number,
  and who already has the chat still gets answers. `SARH_FEATURE_WHATSAPP_BOT=false` and a restart silence it; Meta
  tries undelivered messages again for a while, so late answers can follow when it is switched on.
- **To move it back**: do the stop above. On the test site empty `SARH_WHATSAPP_GATEWAY`, set `SARH_OTP_CHANNEL=chat`, restart, and run
  `php artisan whatsapp:connect` there.
- **Testing later**: Admin › Transport › Try the bot on the test site runs the same code. For real WhatsApp, connect Meta's free test
  number (1.11, end) with its own account number in `SARH_WHATSAPP_BUSINESS_ACCOUNT_ID`: it does not touch the live number.
- **Before Meta has verified the company**: the bot may answer everyone who writes first. News to people who have not
  written for 24 hours reaches 250 different phones a day (2,000 once verified), and a sign-in code comes only in the chat.

### 1.20 The three product cards

Once, after the release that has them, in the app's Terminal:

```bash
php artisan sarh:products
```

It prepares bitumen 60/70, sulfur and crude oil and lists what else is still on the site. `php artisan sarh:products --only`
also hides those; nothing is deleted. It can run again: a card that is ready is left as staff changed it, and only
`--replace` writes it anew.

Crude oil is prepared but hidden, on the site and in the bot: Settings › Sales, "What we sell" shows or hides a product in both.

After that everything is in the admin: Categories for the picture, texts, choices and packing of a card, Products and
grades for full specifications and photos, Pages › Our products for the photos under the cards (those of the type Lab go to "Bitumen testing"). A new category that is published is a new card.

A request goes on in WhatsApp with the bot when the bot is live and its number is in Settings › WhatsApp bot. Until then,
keep that number empty and it goes to the number in Settings › Sales. "Continue website requests with the bot" there turns
it off by hand. Try it once with your own phone: the bot must answer with the number of your request.

### 1.21 Sign-in with Google, and companies that register themselves

**Google**, once for both sites, at console.cloud.google.com with an account of the company:

1. Make a project, then **Google Auth Platform › Get started**: the name صرح الأفق, a support e-mail, audience **External**.
2. **Branding**: the site, its privacy page, and the authorised domain `sarhalofuq.com`. **Data access**: only `openid`, `email` and `profile`.
3. **Clients › Create client › Web application**, with these authorised redirect URIs, exactly:
   `https://staging.sarhalofuq.com/auth/google/callback` and `https://sarhalofuq.com/auth/google/callback`.
4. **Audience › Publish app**. Until then only listed test accounts can sign in.
5. In Coolify, on the test site first: `SARH_GOOGLE_CLIENT_ID`, `SARH_GOOGLE_CLIENT_SECRET` and `SARH_FEATURE_CLIENT_PORTAL=true`. Redeploy.

Try it at `/account`: the button "Continue with Google", then a phone number. `redirect_uri_mismatch` on Google's page means that an
address in step 3 is not exactly the same. `APP_URL` has to be the address people open. Without both values the button is not there.

**Companies that register** come with a bell and a number beside Admin › Transport › Companies. Open the company, call its number,
look at its products and place, then **Approve**. "The number is not confirmed" means it was typed after Google: call before you approve.
The new factory is then offered for orders of its products. In the bot, a factory in Iraq writes **مصنع**.

## 2. Releasing

### 2.1 Staging

Merge a pull request into `main`. CI runs, including a build of the image, which must
boot, migrate, serve and back up. When CI passes, the Deploy workflow asks Coolify to
deploy staging. Staging asks for a password (user `sarh`, `SARH_STAGING_PASSWORD`), and
search engines are kept out.

### 2.2 Production

Tag the commit on `main` that staging showed working:

```sh
git switch main && git pull
git tag -a v2026.12.21 -m "…what changed…"
git push origin v2026.12.21
```

The Deploy workflow checks the tag is on `main` and that CI passed on it. It then moves the
`production` branch to it and asks Coolify to deploy.

Coolify builds the image. The new container starts beside the old one:
1. it caches configuration, routes (`route:trans:cache`), views and Filament;
2. it runs `migrate --force`;
3. it takes traffic once `/up` answers.

The old container then gets 60 seconds to finish its jobs. Never run `route:cache` or
`optimize`: they break the Arabic and English routes (ADR 0001).

**Migrations run while the previous release is still serving.** Write them so that the
running code keeps working:
- add a column before the code uses it;
- remove it one release after the code stops using it.

Before a migration that changes or deletes data, press **Back up now** (Admin ›
Settings › Backups).

### 2.3 Rolling back

Coolify › app › **Rollback**: pick the previous image and deploy it. This is quick and
does not rebuild. A rollback does not undo migrations: if a migration lost data, restore
the database from the backup made before the release (section 4.3).

Leave the `production` branch where it is; the next tag moves it on.

## 3. Watching

- **Admin › Dashboard › Server health** (owner and admin) shows the checks the scheduler
  runs every minute:
  - disk space (warning at 75 %, failure at 90 %);
  - database, Redis, cache, the job queue and the scheduler;
  - debug mode off, the production environment and cached configuration;
  - the newest backup on each destination (no older than 26 hours);
  - `storage/app` is a volume, and no stored file is missing (a warning on the dashboard only, not mailed).

  A failure is mailed to `SARH_OPS_EMAIL` (at most once an hour per check).
- **Admin › Settings › Job queue** opens Horizon (`/admin/horizon`): failed jobs, with
  retry. It is open to owner and admin with two-factor sign-in.
- **Missing files**: `su -s /bin/sh -c "php artisan sarh:files --list" www-data` counts, by kind, the files that the
  database knows and the disk has not, and gives the numbers of their records, never names. It changes nothing.
  Restore them from a backup (4.3). Without one:
  - the pictures of the product cards: `sarh:products --only --replace` as the web user. It also writes the texts,
    choices and packing of the cards anew;
  - everything else has to be uploaded again in the admin.
- **Logs**: Coolify › app › **Logs** (nginx errors, PHP and Laravel at `warning` and
  above). Errors with their context go to Sentry, tagged with the deployed commit.
- **Terminal**: Coolify › app › **Terminal**. Run artisan as the web user:
  `su -s /bin/sh -c "php artisan …" www-data`.

## 4. Backups

### 4.1 What and when

Every night at 02:00 Baghdad time the app makes one zip:
- the database dump;
- `storage/app/public/media`;
- `storage/app/private`.

It is encrypted (AES-256, `BACKUP_ARCHIVE_PASSWORD`) and checked after it is written. It
goes to every disk in `BACKUP_DISKS`:
- `backups-s3`: Contabo Object Storage;
- `backups-offsite`: a second provider, such as Cloudflare R2 or Backblaze B2.

Kept: every backup of the last 7 days, then one a week for 4 weeks, then one a month for 6
months. Cleanup runs at 01:30 and a check at 09:00; a failure or a missing backup is
mailed.

`BACKUP_DISKS=backups` (the default, on this server only) is for development; the admin's
Backups page warns while it is set.

### 4.2 Back up now

Admin › Settings › **Backups › Back up now**: the scheduler starts it within a minute. It
appears on the same page when done. From the terminal:
`su -s /bin/sh -c "php artisan backup:run" www-data`.

### 4.3 Restoring

Do this on staging first, every three months, and note the date in the changelog of the
release after.

Drills so far:

- **20 December 2026**, on a development machine, before the first deploy. An encrypted
  backup of the development database and its 22 photos (26 MB) was used:
  - `unzip` refused it, as expected, and `7z x` opened it with the password;
  - the dump loaded with the `mariadb` client into an empty database;
  - all 29 tables came back with the same row counts, and the photos byte for byte.

1. Get the zip. Admin › Backups shows the newest. Fetch it with any S3 client, e.g.
   `aws s3 cp s3://<bucket>/sarh-alofuq/<date>.zip . --endpoint-url https://eu2.contabostorage.com`.
2. Open it with 7-Zip (`7z x <date>.zip`); `unzip` cannot open AES-256. It asks for
   `BACKUP_ARCHIVE_PASSWORD`. Inside are:
   - `db-dumps/mariadb-sarh_alofuq.sql`;
   - `public/media/…`;
   - `private/…`.
3. On the server, find the containers: `docker ps --format '{{.Names}}  {{.Image}}'`.
   Coolify names them after the resource UUIDs.
4. Put the site in maintenance:
   `docker exec -u www-data <app> php artisan down --retry=60`.
5. Load the database. This replaces the tables in the dump:

   ```sh
   read -rs DBPASS   # the DB_PASSWORD from Coolify, not echoed or kept in the history
   docker exec -i -e MYSQL_PWD="$DBPASS" <mariadb> mariadb -u sarh sarh_alofuq \
     < db-dumps/mariadb-sarh_alofuq.sql
   ```

6. Put back the files:

   ```sh
   docker cp public/media/. <app>:/var/www/html/storage/app/public/media/
   docker cp private/. <app>:/var/www/html/storage/app/private/
   docker exec <app> chown -R www-data:www-data /var/www/html/storage/app
   ```

7. Bring it back:

   ```sh
   docker exec -u www-data <app> php artisan migrate --force
   docker exec -u www-data <app> php artisan responsecache:clear
   docker exec -u www-data <app> php artisan up
   ```

   Then check the home page, a grade page with photos, and the admin.

A new server: steps 1.1–1.6 with the same `APP_KEY`, then the restore above.

## 5. Looking after it

- **Updates**: Dependabot opens pull requests each Sunday:
  - Composer, npm and GitHub Actions;
  - the PHP, Composer and Node images in the Dockerfile.

  CI checks each one. Merge, check staging, release. Update Coolify itself from its
  dashboard, and the server's packages with `unattended-upgrades`.
- **Cloudflare's addresses**: the app believes the visitor's address only from a request
  that came through Cloudflare. It uses the list in `config/sarh.php` (`cloudflare_ips`).
  Twice a year, compare that list with https://www.cloudflare.com/ips-v4 and
  https://www.cloudflare.com/ips-v6.
- **Content security policy**: before adding a third-party script, font or frame, add its
  origin in `App\Http\Middleware\SecurityHeaders`. To try a change without breaking
  anything, set `SARH_CSP=report`: the browser console then shows what would be blocked.
  `tests/Browser/SecurityPolicyTest.php` fails if a page loads something the policy blocks.
- **Secrets**: rotating `APP_KEY` logs everyone out. It also breaks encrypted columns and
  older backups' encrypted data, so only rotate it with a plan. Every other secret is
  rotated by changing it in Coolify and redeploying.
