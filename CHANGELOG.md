# Changelog

All notable changes to this project are recorded here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Security

- Livewire 4.4.14, for a critical advisory of 29 December 2026 (code could be run on the server through components with pages), nette/php-generator 4.2.7 (high,
  the earlier fix was incomplete) and OpenSpout 5.20.2 (two medium ones: memory exhaustion from crafted spreadsheets).
- egulias/email-validator 4.0.7 and nette/php-generator 4.2.6, for high advisories of 28 December 2026 (command injection in mail addresses, slow checks of long domains,
  untrusted input printed as code), league/commonmark 2.12.0 (medium) and nette/utils 4.1.7 (low).
- Carbon 3.17.0, for a medium and a low advisory of 26 December 2026 (slow parsing of very long dates and intervals).
- eloquent-power-joins 4.4.1, for a high advisory of 24 December 2026 (SQL injection through sort and operator arguments).
- spomky-labs/pki-framework 1.6.5, for a medium advisory of 23 December 2026 (slow check of a crafted certificate chain).
- OpenSpout 5.16.2, for a high advisory (memory exhaustion from a crafted spreadsheet). Filament
  still asks for version 4, so `composer.json` presents it as 4.33: Filament's own XLSX export
  action must not be used until Filament supports version 5. Our export does not use it.
- In the Excel export of quotation requests, text a visitor typed is never read as a formula.

### Added

- Delivery step 45: a client follows a request by its number in the WhatsApp bot, and gets the price there. See ADR 0035.
  - The message with the number has a button "Track request". Writing the number, in any way people type it, shows the request, its status and its price.
  - "Send the price" on a request in the admin: price per ton, quantity, terms and last day, with the message as the client will read it.
    The bot sends it in the client's language; the text is edited in Settings › Sales.
  - A new price is numbered `-R1`, `-R2`. The request's page shows whether each one was delivered and read, and can send it by hand.
  - One new message template for Meta, `client_offer_ready`, for chats that are older than 24 hours.
- Delivery step 44: Kurdish (Sorani) in the WhatsApp bot, for clients in Iraq who do not read Arabic. See ADR 0034.
  - The welcome in Iraq and Syria names English, Kurdish and the word *Language* for the other languages. Its three buttons stay.
  - The whole quotation request, the account and the shipments are in Kurdish. Drivers and factories go on in Arabic.
- Delivery step 42: bitumen shows its four market names with their standards wherever it showed only ASTM D946 (ADR 0025): 60/70 (ASTM D946),
  VG 30 (IS 73), PG 64-22 (AASHTO M 320) and 50/70 (EN 12591).
  - On the page of the grade, its card, the home page and the request form, with the note that the test certificate says which standards are covered.
  - They come from the choices of the card in the admin: a change there changes all of them. The table of full specifications keeps ASTM D946,
    because its values are the limits of that standard.
- Delivery step 41: uploaded files cannot be lost silently again (ADR 0008). The live site had no storage volume, so a release deleted its photos.
  - In production the container does not start without a volume at `storage/app`; the running release stays.
  - A notice on every admin page for owner and admin, and a failed health check that is mailed, while the volume is missing.
  - `php artisan sarh:files` counts the stored files that are missing, by kind, without names. The dashboard shows their number.
- Delivery step 40: the website says when an inspection report is issued (ADR 0025). The home page, the quality page and both product pages promised
  an inspection and a certificate for every shipment. They now say: for every new bitumen contract, or every two months with the same client, and
  less often for sulfur. A migration corrects the texts in the admin, except those that staff changed.
- Delivery step 38: the request form knows who is signed in (ADR 0025).
  - WhatsApp number, name, company and country come from the account, also a number typed after signing in with Google. A line says so, with
    "Use other details" to clear them. Every field can be changed.
  - Fixed: when the site was updated while a page was open, the request form in it had an empty country button without a flag. The page now
    loads again by itself, once, and comes back to the form.
- Delivery step 37: the addresses of accounts have a random code instead of a number, such as `/account/k7m4q9tzw2c/requests`. See ADR 0032.
  - The last letter says the type of account: `c` merchant, `f` factory, `t` transport company, `b` customs broker. It only informs; nothing opens because of it.
  - Customs files and their papers have a random code as well. Links that were sent with a number still open for whoever may see them.
  - New tests try every address of the accounts from every type of company, and get nothing of another company.
- Delivery step 36: one phone field for the whole website (`x-phone-input`, ADR 0025).
  - The country code has the flag and opens a list to search in, by Arabic or English name, short name (UAE, UK) or code.
    On a phone it fills the screen. The countries used most come first.
  - A whole number that is pasted or filled in by the browser chooses its country by itself.
  - The request form, the company sign-in and later forms all use the same one.
- Delivery step 35: factories and other companies register themselves, and Google comes before the code. See ADR 0031.
  - `/account` says who it is for and leads to a registration page. The kind of account comes first (merchant, factory or supplier, transport
    company, customs broker), then the few questions of that kind. Drivers are sent to their app.
  - "Continue with Google" on the website, with the code on WhatsApp as the second way. Whoever comes with Google gives a phone number; a number
    we know already is confirmed once with the code. The bot and the driver app sign in as before.
  - Factories say what they supply and where they are, and if they like how many trucks they load a day, which bodies and when. In Iraq they can
    do it in the bot too, by writing "factory".
  - Staff get a bell, check the company and approve it with one button, with a message on WhatsApp for it. Before that it opens nothing.
  - An order asks for the product first and then offers the factories that supply it before the others. Companies, places and orders are filtered by product
    and by factory, and the truck map shows the factories.
  - The privacy page says what we keep about a company and what we take from Google.
- Delivery step 34: one factory for each contract, and its drivers for the security permit. See ADR 0029.
  - An order names its factory, the same for all orders of a contract. No load or truck of it can be sent to another one.
  - "Drivers' file for the factory" on an order, a load and the list of drivers: an Excel file with a row for each driver, all the
    rows of the paper form as columns, and the company they load for. It says which rows of a form are empty.
  - Factories have a new page in their account, "Orders and drivers": each order with its company and the drivers who accepted, and
    their file to download. A factory only sees drivers who will load at its own sites.
  - Every download is logged, and the privacy page tells drivers what the factory gets.
  - Permit lists (البرقيات), see ADR 0030: the drivers of one trader for one route (Basra, Jordan or Syria) at one factory, valid for a month. Staff
    upload the trader's Excel file of driver forms, see what is missing in each row, and send the list to the factory, which downloads it, marks
    who got no permit, and says when it was given.
  - Only a driver on a valid list for the same trader, factory and route can take a load, once "Loading only with a security permit" is on for the factory.
    A driver may be on the lists of several routes.
  - Orders can say that the trader sends the trucks: the loads go only to the drivers on the trader's list, without a fee or points from us, and the trader
    sees who drives. Drivers new to us get a file when the permit is given, and sign in with their phone.
- Delivery step 33: the line from the offer to the last truck does not come loose. See ADR 0028.
  - "Turn into an order" proposes the number of the contract from the offer's: the same country and serial, today's date and the letter `C`.
    A number that does not fit the offer, or belongs to another client, is refused with the reason. The bot no longer gives a new offer
    the serial of a contract that was typed by hand.
  - An order has buttons to confirm, complete, reopen and cancel it. Cancelling ends its loads and stops trucks not loaded yet, with the reason;
    loaded trucks finish their trip. Before, drivers could go on accepting loads of a cancelled order.
  - When all of an order has arrived, the office's bell says so, and the order can be completed.
  - The order shows what is announced without a driver, what was delivered, and any tons above the order. Announcing more trucks than it
    needs gives a warning.
  - Shipments and orders are found by the number of the contract. The client sees it on their orders.
  - Fixed: a truck could carry another product than its order; client and product of an order could change under its trucks; a request could be marked
    lost while its order went on; two people could make two orders of one request; each new order of a client made their place again.
- Delivery step 32: the bot leads clients abroad to a numbered quotation, and has a way back everywhere. See ADR 0027.
  - Numbers from outside Iraq and Syria are offered "Request a quote" and the language. "Talk to our team" comes with the number of
    their request. The menu of Iraqi and Syrian numbers stays as it was.
  - A request from the bot gets the number of an offer in the company's format, such as `SO-20261219-THA-000003-O`. The country is that
    of the phone, and each country has its own serial. Settings › Sales holds the last serial given by hand, so none is given twice.
  - "Back" goes to the question before and keeps the other answers; "Main menu" leaves the request. Lists, the registration of drivers and
    later pages have them too. Where no button fits, the words do it, in all ten languages.
  - The message with the account and the code keeps its buttons: the link to the account stands in the text.
- Delivery step 31: the public site on phones and tablets. See ADR 0026.
  - A bar under the thumb with Products, WhatsApp and "Request quotation" on phones and tablets. It takes the place of the floating
    button, which covered the text, and steps aside while the page shows the same buttons itself.
  - The home page opens on phones and tablets with the landscape of the mark, and the sun rises over it once. Both buttons are on
    the first screen of common phones.
  - The other language is one tap away in the header, no longer only inside the menu.
  - Tablets show the products side by side, and the menu fits small phones and phones held sideways.
  - Pages are shorter: tighter sections, the facts of a product in one row, and the footer links in columns.
  - Fixed: the page of a grade slid sideways on phones; iPhones zoomed into the request form; the request sheet showed hardly a
    field on short screens; the standard of a product stood on the wrong side in Arabic; text touched the band on a category page.
- Delivery step 30: product cards that take the request, and a list of contacts. See ADR 0025.
  - The products page shows a card for each product, with its picture, main specs, what to choose and "Request quotation".
    Pictures, texts, choices and packing are edited in the admin, and a new published category is a new card.
  - `php artisan sarh:products` prepares bitumen 60/70, sulfur and crude oil on the live site. The sulfur, in lumps and powder, has
    real photos and values marked as typical. A heated tanker is no longer offered for it, also in the bot.
  - Clients swipe through the photos of a card and open them full screen. Under the cards is a gallery of real photos from our
    sites, and one of bitumen tests. All are managed in the admin (Categories and Products, Photos; Pages, Our products).
  - A card has a line about inspection reports (Categories, "Inspection line"): SGS reports are issued for bitumen and sulfur.
  - Settings › Sales has "What we sell". Crude oil is not ticked: it is hidden on the site and in the bot, in all languages.
  - The request form asks for the WhatsApp number first and is shorter: the destination is optional and the rest is under
    "More details". The country follows the browser's time zone.
  - The request goes on with the WhatsApp bot once it is live, until then with sales (Settings, Sales). The bot
    recognises its number and confirms it to the phone that sent it.
  - Sales › Contacts: everyone who asked for a price, one for each WhatsApp number, with filters and Excel. New offers go
    only to those who ticked the separate box for them.
- Delivery step 29: bitumen, sulfur and crude oil in the WhatsApp bot, in all ten languages. See ADR 0024.
  - A client chooses one of the three with a button, or writes its name, also when the website has no products yet.
  - Our 60/70 bitumen is offered under the names of the markets, their own first: 60/70, VG 30, PG 64-22, 50/70, and 70#
    in China, БНД 50/70 in Russian, AC 60/70 in Thailand. Sales see the name and the standard on the request.
  - A driver chooses the same three. Loads of a product are shown to them also when its grade is published later.
  - In the admin, "Product in the bot" on a category says which of the three it holds, and staff can see, change and
    filter by what a driver carries.
- The way to move the WhatsApp bot from the test site to the live site, and back: runbook 1.19. `whatsapp:connect` asks before it takes
  the messages from another server and refuses while the simulator is on, and `whatsapp:check` says where they go now.
- Delivery step 28: the driver's file fills itself from the paper form. See ADR 0010, section 6.
  - Photos are read through OpenRouter (`google/gemini-3.8-flash`), only on hosts that keep no data. Set
    `SARH_READING_API_KEY` to an OpenRouter key.
  - When every row passes the checks, the driver's and the truck's details are filled at once. Before, they waited for
    the driver's answer.
  - The driver's page shows whether the form was read and why not, reads the photo again, and opens the doubtful rows
    beside the photo for our staff to correct and save.
  - The driver's page says "Inside and outside Iraq" in words, beside the list of countries.
- Delivery step 27: eight more languages for buyers in the WhatsApp bot. See ADR 0023.
  - Hindi, Turkish, Chinese, Vietnamese, Bengali, Russian, French and Thai, for the price request, the account and its
    code, shipments and reaching our team. Clients abroad are still greeted in English.
  - A "Language" button opens the list. The bot also follows a client who writes in one of them.
  - Staff see the language of each chat in the list of chats.
- Delivery step 26: a welcome in the WhatsApp bot that sells, in the client's language. See ADR 0022.
  - The price request comes first. "تسجيل سائق جديد" is offered only to numbers from Iraq and Syria.
  - The language starts from the country of the number and follows what the client writes. "English", "عربي" and a
    button change it at any time.
  - A photo from someone new is read only after they say that it is a registration form.
  - All Arabic texts of the bot, with the templates, are in professional Arabic instead of dialect. Run
    `php artisan whatsapp:templates` after the update.
- Delivery step 25: accounts from the WhatsApp bot. See ADR 0021.
  - The bot greets people it does not know with the company's logo and three buttons: driver, price request, staff.
  - A price request is written in the chat, one question in each message. Before, the bot sent people to the website.
  - A sent request opens the client's account, and a sent form the driver's. The same message carries a sign-in code
    for the website or the driver app with the same number. "رمز" or "code" brings a new one at any time.
  - `SARH_OTP_CHANNEL=chat`: the sign-in pages open the bot's chat for the code, so sign-in works without Meta's
    template. When sending the template fails, the pages do the same.
  - Limits: a code a minute and five an hour for each phone, five price requests a day, and 3,000 answers an hour for
    all chats together (`SARH_WHATSAPP_PER_HOUR`).
- A load says which truck it needs, a tank or a flatbed. Drivers with the other kind do not see it and cannot take it.
- Drivers from Syria with flatbed trucks. The app and the admin ask where the driver is from, and then ask for
  their own ID number and plate instead of the Iraqi ones. Iraqi drivers say whether they drive a tank truck or a
  flatbed. See ADR 0009, section 4.
  - The WhatsApp bot asks where the driver is from only when the Iraqi rows of the form are empty or do not fit, and
    asks Iraqi drivers whether the truck is a tank truck or a flatbed.
  - Fixed: several new phones asking for a sign-in code at the same moment could get an error.
- Delivery step 22: القبان, the slip of the factory's scale, as its own paper. See ADR 0019.
  - The driver photographs it in the app, also without internet. The trip does not wait for it.
  - The WhatsApp bot takes it too: after البوجر, or before it with the button "ورقة القبان".
  - Staff see it beside its photo with what does not fit, and confirm or correct the weight (Shipments, tab "To weigh").
  - Its net weight is the loaded quantity: the shortage, the merchant's page and the driver's history use it.
  - The number of a manifest (منافيست) is read from the foot of the form.
- Review of البوجر, the manufacturers' Excel files and the driver's app without internet:
  - Fixed, Excel files: tons beside kilograms, headings on two lines, "34,81" and "34.81 (34810)" gave wrong weights;
    only the first page with our headings was read; one mistyped year stopped the whole file; the same file again
    undid what our staff had corrected or taken back.
  - Fixed, البوجر: the office could not enter a leaving time from the last three hours, a leaving time in the future
    marked the truck as gone, and a manufacturer could confirm another driver's certificate by saving it unchanged.
    More ways to write dates, times and headings are understood, also from Kurdish and Persian keyboards.
  - Fixed, without internet: a step or photo was thrown away when something other than our server answered (a firewall,
    a slow upload) or when the driver's account was stopped during a trip; one request that hung held up all others;
    steps went out in the wrong order after the phone's clock moved back.
  - Fixed, times: a note from the office changed the time of a driver's offline step, a truck whose old step had
    just arrived was called silent, and phones rang in the morning for a place on a load cancelled in the night.
  - Fixed, pay: a cargo company's driver saw what the company is paid.
  - Fixed, many people at once: drivers of different loads who pressed together, the first trucks of one order,
    certificates of several trucks and new orders could end in "server error"; calling off a load cancelled a truck
    whose certificate photo had just come; an edit page that stood open undid what happened meanwhile.
- Review of loads, trips and pay before the first tests with real drivers:
  - Fixed, amounts: "34,5" typed in a weight became 345, and "1.250" in the driver's fee became 1.25. Only a
    comma between thousands is dropped now; anything else is refused with a message.
  - Fixed, weight: a بوجر that nobody had confirmed already counted as the loaded weight, in the shortage, in
    the merchant's total and in the driver's past trips.
  - Fixed, pay: a cancelled trip with an advance showed an amount still to pay. A payment form that was open
    while a colleague changed the currency recorded the amount in the new currency.
  - Fixed, places: a driver who had finished a trip on a load could ask for a second place and was told it was
    theirs. Drivers who only waited were told that their trip was cancelled. A driver's papers must now be valid
    until the last loading day. Drivers of a cargo company that was deleted could still take loads.
  - Fixed, admin: opening a load again with a last day before its first gave an error page, a load whose
    announcement time was cleared stayed "scheduled" for ever, and a load or order could not be saved after its
    product or place had been deleted.
  - The paper reader is told about scans lying on their side, stamps over numbers, and a certificate with one weight.
- WhatsApp: `php artisan whatsapp:check` says what is ready and what is missing between the server and Meta, and
  `whatsapp:register` opens a new number for sending. `whatsapp:templates` also sends the template of the sign-in
  code, and prints Meta's reason for a refusal. The steps are in the right order in `docs/RUNBOOK.md` 1.11.
  - Fixed: a driver who hides their phone number heard nothing until a template was approved. The bot now asks
    for the number with WhatsApp's own button.
  - Fixed: on the test site Meta could not fetch the photo of a receipt.
- WhatsApp: what a trial of every driver conversation showed. See ADR 0011.
  - Several photos sent at once are each asked about, under the photo itself, and none is lost. While the form is
    being read or checked, another photo is no longer taken for a new form.
  - A form that no new photo can help (no reader, no credit, a provider that is down) goes to staff with a
    notification, and the driver goes on with the other questions meanwhile.
  - A driver can send the new photo of a paper that has run out or will within 30 days, in the chat and in the app.
    Staff are told to write the new date. Before, an expired سنوية stopped the driver's loads with no way out.
  - "I have no receipt" asks before it ends the trip.
  - A request for a person stays on the staff's list until they mark it as done.
  - The list of loads has pages, and says which place is kept for the driver. The message of an approval has a button.
  - A driver who only waited for a load is no longer told that their trip was cancelled.
  - While a question is open, a word for staff, a greeting and the link of a load are understood.
- WhatsApp: what a trial of merchants, staff and heavy load showed. See ADR 0011.
  - Messages wait while our account does not work (an expired token, no payment method, a number that is not
    registered, a template not approved yet) and go out by themselves when it does: news for a day, answers for an
    hour. The health panel says why at once. Before, they were lost.
  - "Talk to staff" can no longer lead back to the bot: Admin › Settings › WhatsApp bot refuses the bot's own number.
  - Merchants: a tracking number is found however it is typed, a wrong tap on "I am a driver" is undone, a list
    that is too short says where the rest is, and the first answer is in the language of their request.
  - Cargo companies, manufacturers and brokers who write are shown the way to their account.
  - The photo of a receipt is always one that WhatsApp takes (JPEG, at most 2000 pixels).
  - "Try the bot" shows the buttons of approved messages. The chats show the company of a merchant.
  - Phone fields in the admin take Arabic digits.
  - Fixed: when many new people wrote at the same moment, some of their first messages ended in an error (170 of 480 in a test, now none).
- Settings for the test site, ready to paste into Coolify: `docker/coolify.staging.env.example`. Six values to
  fill, and everything can be tried without WhatsApp or a mail provider (`docs/RUNBOOK.md` 1.4).
  - Fixed: a site that runs as `staging` had no queue workers, so photos, emails and the bot would have waited forever.
- Delivery step 21: merchants in the WhatsApp bot. See ADR 0011.
  - A merchant who writes to the bot sees their orders and trucks: the stage, the expected day, the
    weight, the number of the بوجر, and the photo of the receipt. They see the state of their
    quotation requests and can ask for a new one.
  - They are told when a truck leaves, arrives and is delivered. They can stop this in the chat,
    and staff in Admin › Settings › WhatsApp bot.
  - The welcome message has a button for people who want to buy.
  - Three new templates need Meta's approval (`php artisan whatsapp:templates`).
  - Fixed: words that begin with some Arabic letters, such as "اكو نقلات؟", were not understood.
- Delivery step 20: one automatic test follows a truck from the announcement to "closed", with the office, the
  driver, the manufacturer, the customs broker and the merchant each through their own page
  (`tests/Feature/Logistics/WholeTripTest.php`). Forms in the Arabic admin panel now say what is wrong in Arabic.
  - A driver says in the app how they want to be paid. The number is kept encrypted, and our staff see it where they
    record the payment, with a warning when it was changed lately (ADR 0014, `docs/RUNBOOK.md` 1.14).
  - The driver's file also takes the truck's insurance and, for someone else's truck, the owner's permission (ADR 0009).
  - The driver's news stay in the order they happened, also when two come in the same second.
  - Fixed: a driver who opened the app again with an unsent step could see it as not done for up to a minute, though
    we had received it.
  - Fixed: on a slow connection, where the truck was at the first step of a trip could be lost.
  - In the driver app the photo buttons turn pale while something is being sent, like the other buttons.
- Delivery step 19: customs clearance, phase 5 of the transport platform. See ADR 0018 and `docs/RUNBOOK.md` 1.18.
  - Each truck that crosses a border has a customs file. It opens by itself when a driver takes the trip and shows which
    papers are missing: those of the order, of the truck, the بوجر and the driver's own.
  - The whole file downloads as one ZIP, with an Excel sheet of everything to declare.
  - A customs broker signs in on the website, declares, says what customs ask and when the truck is cleared. It sees the
    driver's papers only until then, and each opening is logged.
  - The driver is told when the road is open, and the trip goes on to "customs cleared" by itself.
  - Our staff see what clearing costs, what it saves against the price before, and how long it takes.
- Delivery step 18: the drivers' loyalty program, phase 3 of the transport platform. See ADR 0017 and
  `docs/RUNBOOK.md` 1.17.
  - A driver earns points for each closed trip, more across a border, on Eid days and for a clean delivery, and for a
    driver they brought. Never for speed.
  - Levels by the trips of the last 12 months. New loads open to the higher levels first, with a countdown for the others.
    A driver who cancels late or does not come three times in 90 days loses this head start until the time has passed.
  - Drivers choose rewards in the app. Our staff approve, hand over or refuse, and see what the program costs for each trip.
  - Closed until the owner opens it. Points are counted from the first trip.
- Delivery step 17: accounts for merchants, cargo companies and manufacturers on the website, phase 2d of the
  transport platform. See ADR 0016 and `docs/RUNBOOK.md` 1.16.
  - A merchant sees how much of an order has arrived, every truck with its stages and expected day, and
    confirms the weight and the seals. Never the driver, our supplier or a price we pay.
  - A cargo company takes places on open loads for its own drivers, waits, cancels, and sees each trip with
    what is paid and what we owe.
  - A manufacturer writes the بوجر for the trucks at its sites, or sends the Excel file, and sees at once what
    was accepted.
  - Admin › Transport › Companies: a page for each company with the people who may sign in, and an invitation
    for WhatsApp. Shipments have an expected arrival.
- Delivery step 16: news on the driver's phone, trips without internet, late trucks and a map, phase 2c-2 of
  the transport platform. See ADR 0015 and `docs/RUNBOOK.md` 1.15.
  - The app has a list of news with a bell, and the phone rings for it when the driver allows that: new loads,
    a place that came free, a trip given or cancelled, a certificate to photograph again, payments. Never at
    night. It needs a key pair (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`).
  - Steps and photos of a trip work without internet. They are kept on the phone and sent in order
    when it is back.
  - Drivers are told 30, 14 and 3 days before their licence, سنوية or passport ends.
  - Admin › Transport: a tab and a bell for late trucks, and a map of where each truck was last seen.
- Delivery step 15: the trip's papers, the truck's place and the pay in the drivers' WhatsApp bot. See ADR 0011.
  - The driver photographs the بوجر in the chat and drives on; the chat asks again when the photo shows
    something else. The photo of the receipt ends the trip, "I have no receipt" too, and the photo can still
    come for two weeks.
  - A location sent in the chat during a trip is kept with it. The driver is told what was paid and what is left.
  - At 17:00 a driver whose بوجر or receipt is missing since the day before is reminded once.
  - Two new templates need Meta's approval (`php artisan whatsapp:templates`).
- Delivery step 14: the delivery, the driver's pay and where the truck is, phase 2c-1 of the transport
  platform. See ADR 0014 and `docs/RUNBOOK.md` 1.14.
  - The driver ends the trip with a photo of the customer's receipt, or says that there was none. "My pay"
    shows what is owed, what was paid and every past trip.
  - Admin › Transport › Shipments: confirm the received weight and the seals, with the shortage against
    the بوجر; record, void and list payments; change the fee with a reason. Tabs show what waits.
  - The place of the truck is saved at each step and while the app is open, only during the trip, and
    deleted 90 days after the delivery. The privacy page says so.
  - A shipment can be closed only after its delivery is confirmed.
- Delivery step 13: بوجر, the manufacturer's loading certificate, phase 2b of the transport platform.
  See ADR 0013 and `docs/RUNBOOK.md` 1.13.
  - The driver photographs the بوجر in the app and drives on. It is read by AI and held against the
    trip and the manufacturer's file; a person decides whatever does not fit.
  - Admin › Transport › Loading certificates: an Excel file for each manufacturer with the trucks that wait, the
    returned file with the result of every row, and the certificates that need a look. A number
    or a seal counts once at each manufacturer.
  - "Loaded" now comes from a confirmed بوجر at a manufacturer. A trip cannot be closed without one.
  - Products have a density range, and Settings how far the weight may be off (15%).
- Delivery step 12: loads and trips in the drivers' WhatsApp bot. See ADR 0011.
  - A driver opens a load from the link in the group, by its number or from a list, sees the pay,
    and takes it, waits for a place or gives it up. A driver who is not registered yet registers
    first and is brought back to the load.
  - On the trip there is one button for the next step: at loading, at the border, across, at the
    customer. The chat says when a place comes free, when staff confirm loading or change
    something, and the day before loading.
  - Single drivers are told of a new load only when the group left places, within a monthly limit,
    and can stop these messages. The bot's number and the limits are in Admin › Settings ›
    WhatsApp bot. New templates need Meta's approval (`php artisan whatsapp:templates`).
- Delivery step 11: orders, load announcements and shipments, phase 2a of the transport platform.
  See ADR 0012 and `docs/RUNBOOK.md` 1.12.
  - Admin › Transport › Loads: announce a product, a route and a number of trucks, now or at a set
    time, to every suitable driver or to chosen ones. Copy the text for the drivers' WhatsApp group,
    add a driver by hand, change the number of trucks, close, cancel or repeat a load.
  - The driver app shows the loads that suit the driver. They take one with two taps, or wait when it
    is full. A place that comes free is offered to the next in the list for 30 minutes. A shared
    link opens its load, also after signing in.
  - "My trip" in the app: one button for the next step, whom to call and the map at both ends, and
    the stages of the trip. It opens without internet.
  - Admin › Transport › Shipments and Orders: every truck with its history, and how much of an order
    has a truck. An order can be made from a won quotation request.
  - Admin › Settings › Loads and trips: the time to answer an offer, what counts as a late
    cancellation, and how long a full load stays visible.
  - Seven new addresses in the API, with `Idempotency-Key` so that a repeated press is done once.
- A merchant whose company staff already entered is attached to it at the first sign-in.
- Delivery step 10: the drivers' WhatsApp bot, first part. See ADR 0011 and `docs/RUNBOOK.md`
  1.11. Off until `SARH_FEATURE_WHATSAPP_BOT` is on.
  - Registration in the chat: the driver sends a photo of the paper form, corrects only what is
    unclear, taps what they carry and where, and hears when they are approved or what to
    correct. The four optional papers can follow. The app and the chat share one file.
  - "Talk to staff" opens a chat with the company's own WhatsApp number, set in Admin ›
    Settings › WhatsApp bot. Voice messages and three unclear messages lead there too.
  - Admin › Transport › Driver chats: who writes, who waits for a person, and an estimate of the
    month's cost. "Try the bot" plays the driver without WhatsApp, outside production.
  - Every message is saved before it is sent or answered, once, encrypted, and its text is
    forgotten after 90 days. A message lost with a worker is picked up within minutes.
  - `php artisan whatsapp:templates` sends the message templates to Meta for approval, and
    `whatsapp:connect` points Meta's deliveries at this server.
  - The privacy page says what we keep about drivers and merchants, and what leaves the country.

- Delivery step 9: drivers, companies and merchant accounts, phase 1 of the transport
  platform. See ADR 0009 and `docs/RUNBOOK.md` 1.9. Everything public is off until
  `SARH_FEATURE_DRIVER_APP` and `SARH_FEATURE_CLIENT_PORTAL` are on.
  - Sign-in by phone with a six-digit code on WhatsApp (Meta's Cloud API), for drivers and
    merchants. Staff keep e-mail, password and two-factor; a phone never opens a staff
    account.
  - The driver app at `/driver` (Arabic) and `/driver/en`: installable, opens without
    internet, registration from a photo of the paper form, then the driver's availability,
    products, countries and file. Drivers confirm their phone again every 30 days. Its API is `/api/v1`, described in
    `docs/api/openapi.json`.
  - The paper form is read by an AI provider and checked with Pydantic (`reader/`, ADR 0010).
    The driver is asked only about rows that are missing, unclear or wrong. Photos of the
    national ID, licence, سنوية and passport are optional, now or later. Off until
    `SARH_READING_API_KEY` is set: the photo is kept and the driver types.
  - Admin › Transport: drivers (approve, send back with a reason, suspend, message on
    WhatsApp, papers that expire within 30 days), companies (merchants, manufacturers,
    cargo companies) and sites. Drivers can be independent or work for a cargo company.
  - ID numbers, family names and addresses are encrypted, document photos are on the private disk, and
    each opening by staff is logged. New permissions: `logistics.view` (owner, admin,
    sales), `logistics.manage` and `drivers.private` (owner, admin).
  - "My requests" at `/account`: a merchant confirms the phone a quotation request was
    sent from and follows its status; the company named in it becomes a pending merchant.

- Delivery step 8: deployment, CI/CD, backups and health checks. See ADR 0008 and
  `docs/RUNBOOK.md`.
  - A `Dockerfile` for Coolify on the Contabo VPS: one container with nginx, PHP-FPM 8.4,
    Horizon and the scheduler. On start it caches configuration, the localized routes,
    views and Filament, then migrates. A volume keeps `storage/app` between releases.
  - Cloudflare in front: the visitor's address is taken from `CF-Connecting-IP` only
    when the request came through Cloudflare, so rate limits count visitors.
  - Security headers on every answer: content security policy (`SARH_CSP`), HSTS in
    production, `nosniff`, frame and referrer policies, a permissions policy. A staging
    password (`SARH_STAGING_PASSWORD`) with `/up` left open.
  - `/up` answers 500 when the database or Redis is down. Health checks every minute
    (disk, database, Redis, cache, queue, scheduler, debug mode, environment, cached
    configuration, the newest backup on each destination), shown on the admin
    dashboard to owner and admin and mailed when they fail (`SARH_OPS_EMAIL`).
  - Nightly encrypted backups at 02:00 Baghdad time (database, photos, private files) to
    every disk in `BACKUP_DISKS`: Contabo Object Storage and a second provider. Kept 7
    days, 4 weeks, 6 months. Admin › Settings › Backups lists them and runs one on
    request.
  - Horizon at `/admin/horizon` and Sentry (`SENTRY_LARAVEL_DSN`, released as the deployed
    commit). A new permission, `operations.manage`, for owner and admin.
  - GitHub Actions: CI also builds the image and boots it against MariaDB and Redis.
    Deploy asks Coolify to deploy staging once CI passes on `main`, and production for a
    `v*` tag on `main`. Dependabot proposes updates weekly.
  - Browser tests fail if the content security policy blocks anything on the public
    pages, the quote sheet, the lightbox or the admin.
  - A restore drill (runbook 4.3) on 20 December 2026: an encrypted backup came back
    complete, with every table's row count and every photo matching the source.

- Delivery step 7: search engines, analytics, accessibility and performance. See ADR 0007.
  - Search: canonical and language alternates on every page, share cards with a branded
    default image per language, JSON-LD for the company (every page), each grade as a
    Product with its specs, breadcrumbs, and the office on the contact page; a sitemap
    per language (`/sitemap.xml`) and `robots.txt` that open the site to search engines
    in production only (`SARH_INDEXABLE`).
  - Cookieless analytics, Umami or Plausible, self-hosted (`SARH_ANALYTICS_*`, off while
    empty): quotation opened and sent, WhatsApp opened, spec sheet downloaded, language
    switched. Never in the admin; no personal data in any event.
  - Full-page cache for visitors (spatie/laravel-responsecache), emptied whenever content
    or settings are saved; staff always see the live page.
  - Alt text is required, in both languages, when photos are uploaded or edited; photos
    without it are flagged in the gallery.
  - Browser tests run axe-core on every kind of page and on the open menu, quote sheet
    and lightbox, and check the skip link, focus ring, focus return, 44 px touch targets
    and the analytics events.
  - `scripts/subset-fonts.sh` and `npm run share-image`.

- Delivery step 6: the home page, the content pages and the markets map.
  - Every page of the site map (home, About, Quality, Logistics, Markets, Contact,
    Privacy, Terms) is built from blocks that staff edit, reorder and hide in the admin
    (Content › Pages): opening, statement, product showcase, featured grades, numbered
    list, figures, photo and text, markets map, partner logos, gallery, questions, text,
    contact details and the quotation call to action. Drafts show to staff with a
    banner and stay hidden from visitors. See ADR 0006.
  - The home opening: full screen, the photo drifting slowly under a navy scrim, an
    optional silent film that plays only on fast connections, the headline revealed
    word by word, and a scroll cue.
  - The product showcase: on wide screens each category takes the screen in turn, in
    its own colour, with its photo, its number of grades, standards and loading ports,
    and a link to its grades; on phones and with reduced motion the panels stack.
  - A rail of featured grade cards with previous and next buttons.
  - The markets map: the region from Natural Earth, our markets highlighted, and routes
    that draw themselves from the loading port in southern Iraq to each market. Each
    market is a pin with its name, and the markets are listed under the map.
  - The contact page: office address, hours, email and phone, the WhatsApp and quotation
    buttons, and a map of Iraq with the office, linking to Google Maps.
  - Settings › Company: office address, hours and map point, the office phone, the
    commercial registration number, social profiles, the home page figures and the
    inspection partners. Figures and partners stay hidden until they are set.
  - First drafts of every page in Arabic and English, marked as placeholders.
- Delivery step 5: quotation requests and the WhatsApp flow.
  - The quote sheet: a side sheet on desktop (on the right in Arabic) and a bottom sheet
    on phones that opens at 60% and drags up to 95% or down to close. Every "Request
    quotation" link opens it with the grade and the photo the visitor was looking at;
    the form loads the first time it opens.
  - The form: the grade with its photo and key specs (with "Change"), name, company,
    country, city or destination port, a country code and phone number, email,
    quantity in MT, packing tiles, Incoterm, delivery month, payment and notes, and
    consent. Messages in Arabic and English, Arabic-Indic digits accepted.
  - Each request is stored with its reference (`QR-20261220-0001`, counted per Baghdad
    day), a snapshot of the grade as the customer saw it, the campaign that brought the
    visitor and a hash of the IP address.
  - WhatsApp opens with the message ready: every detail, a short link to the photo and a
    link to the grade page. The success screen shows the reference, a summary and "Open
    WhatsApp". The site records when the customer reached WhatsApp.
  - The browser remembers name, company, country and phone for the next request, with
    "Not you? Clear them".
  - Spam protection: a honeypot (kept as "spam" for staff to check), 5 requests a minute
    per address and 20 a day per phone, and Cloudflare Turnstile once its keys are set.
  - `/quote` shows the form in a page, with what happens after sending.
- `/m/{hash}`: short signed links to catalogue photos. WhatsApp and other link previews
  get a card with the 1200 × 630 photo, the grade name and its key specs; people go
  straight to the large photo. Only photos of published grades and categories.
- New requests email the sales address (in Arabic) and appear in the admin's
  notification bell for owners, admins and sales.
- Admin, Sales › Quotation requests:
  - a table with filters by status, product, country, assignee and date, a badge with
    the count of new requests, and Excel export of the filtered or selected rows;
  - the request page: the grade and photo as the customer saw them, the customer, the
    order, the source and campaign, team notes and the history, with "Reply on
    WhatsApp" (a greeting quoting the reference, in the customer's language), "Change
    status" (with a note) and "Assign";
  - a board with one column per status: drag a card or pick its status from its menu.
- Dashboard: requests today and in the last 7 days, open requests, won and conversion
  over 90 days, the latest 10, and charts by status, product and country.
- Admin, Settings › Sales: the WhatsApp Business number, the sales email and the
  WhatsApp texts in Arabic and English, each with a live preview of the final message.
- Permissions: `quotes.view` and `quotes.manage` (owner, admin, sales) and
  `settings.manage` (owner, admin). Editors do not see quotation requests.
- `x-quote-success`; `x-drawer` gains snap points.
- ADR 0005 and step 5 screenshots in `docs/screenshots/step-05/`.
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

- The bot tells a buyer at any hour that a truck left, arrived or is delivered, no longer only from 7 to 22 in Baghdad (ADR 0011). Drivers' nights stay quiet.
- Delivery step 39: requests from the website get the company's number too, such as `SO-20261227-JOR-000005-O`, from the same serials as the bot
  (ADR 0027). The number of their contract is now proposed and checked against it. `QR-` numbers given before stay valid.
- The bot's confirmation says where the goods go in a line of its own, and no longer puts the client's country behind a port of another country.
- A list opened in the admin's test chat stays open when the chat refreshes.
- Products in the header is a plain link to the catalogue (`/ar/products`,
  `/en/products`), like the other links: the mega-menu dropdown is removed, at the
  owner's request. The categories stay on the products page, the home page and the footer.
- Calmer, clearer motion (ADR 0002, section 7).
  - Scrolling is the browser's own: Lenis is removed.
  - Headings and text reveal as whole blocks with a small 12px rise, never word by word or
    line by line, and have settled before they are read.
  - Figures show their value at once, with no count-up. Parallax and the navy curtain
    between pages are gone.
  - The hero's opening stays as the one staged moment, a little quicker.
- Production and CI run MariaDB 12.3 instead of 10.11. The image installs the matching
  `mariadb-dump` from MariaDB's signed repository, because backups depend on it. All
  feature tests, the image on an empty database, and a backup and restore were checked
  on 12.3. See ADR 0008 §6.
- The admin draws staff initials itself instead of loading them from ui-avatars.com,
  which received each staff name and is blocked by the content security policy.
- Deployment follows Coolify instead of Deployer and hand-built nginx, PHP-FPM and
  Supervisor files (ADR 0008); the spec notes where.
- Lighthouse mobile: 96 to 98 for performance and 100 for accessibility, best practices
  and SEO on the home, category and grade pages in both languages (from 71 to 89, and 69
  for SEO). Sections below the first screen are laid out as they come near; the opening
  animates with CSS; the script bundle loads after the stylesheet, fonts and first image;
  five font files instead of nine, with the Arabic ones trimmed from 135 KB to 78 KB
  (medium text now uses the regular weight, Kufi sub-headings the extra-bold one).
- Contrast and touch targets: small buttons are 44 px; the footer, breadcrumb and other
  text links have 44 px rows on phones; category cards keep their text readable on bright
  photos; breadcrumbs on coloured bands and the showcase labels have full contrast.
- The markets map pins are a mouse-over hint, no longer buttons: the list under the map
  names the same markets.
- The quote form's `quote-sent` event no longer carries the visitor's contact details.
- The language switch drops campaign tags from its link.
- Tailwind no longer scans compiled views in `storage/`, so every build produces the same
  stylesheet.

- The footer reads the office details, phone, registration number and social links from
  Settings › Company instead of `.env`. `SARH_PHONE_E164`, `SARH_CR_NUMBER` and
  `SARH_SOCIAL_*` only give their first values.
- The product showcase pins with CSS and an IntersectionObserver instead of GSAP, which
  is no longer planned (ADR 0002 is updated by ADR 0006).
- The photo manager of the grade form also manages page photos.
- Two sections of the same background in a row now share one gap.
- The WhatsApp number and sales email are now edited in the admin (Settings › Sales).
  `SARH_WHATSAPP_E164` and `SARH_SALES_EMAIL` only give their first values.
- Links to `/quote` no longer use `wire:navigate`: they open the quote sheet.
- The header mega-menu, footer and home page list the published categories from the
  database (cached, cleared when the catalogue changes), linking to each category page.
  The divisions list in `config/sarh.php` is removed.
- The placeholder catalogue now has 14 grades in three categories. Outside local
  development the grades are seeded as drafts, so they never go live by accident.
- Numbers and their units (25 °C, 99 %) no longer break across lines in spec labels.
- Tests run on the MariaDB test database instead of SQLite. CI starts a MariaDB 10.11
  service and installs imagick and jpegoptim.
- Every test uses a fake `media` disk, so uploads never touch development photos.

### Fixed

- In the bot, a client is no longer stuck after the amount of a quotation request. "500 طن متري", "حوالي 500 طن", "ألف طن" and the like are read; ranges and
  other measures are asked again. A packing that is written ("براميل", "drums") is taken, and an unknown one is said to be unknown.
- Review of the staff admin before the owner's own trial:
  - Main photos, PDFs and films uploaded in a form appear on the site. They had been saved where visitors cannot open
    them: files uploaded this way before must be uploaded again.
  - A category, product, spec, packing type or quotation request that is in use can no longer be deleted by mistake,
    and the admin says why. A category in the bin had broken the whole list of products.
  - Arabic digits work in every number, phone, plate and ID field, and searches in lists find a phone number typed as
    0770… or in Arabic digits.
  - Products are found by their Arabic name in the driver and site forms.
  - A button says so when a colleague was faster and nothing was done.
  - Orders, loads and shipments can still be edited after their product or place was deleted.
  - A new product can be saved without specs, and a number that is too large gets a clear message, not an error page.
  - Arabic: the same digits everywhere, no English words left in headings and messages, readable grey hints.
  - The board of quotation requests no longer scrolls the whole page sideways.
- Review of the company accounts and the website before the owner's own trial:
  - Drivers and companies stay signed in on their phone. They had needed a new code after two hours.
  - Phone fields in the admin take Arabic digits and numbers copied from WhatsApp.
  - Cargo companies can open the older pages of their finished trips.
  - When a place on a load has gone, or a truck already has its بوجر, the page says so instead of showing an error.
  - The بوجر form refuses times that do not exist, such as 25:70.
  - The result of an Excel file says when nothing was filled in, never shows an earlier file's result, and speaks to
    the manufacturer in its own words.
  - When a session has ended, a company's page goes to the sign-in instead of showing "403 Forbidden".
  - Error and maintenance pages in Arabic and English, with a way back to the site.
  - Quote form: the quantity can be typed with Arabic digits.
  - Before there is a WhatsApp number, the chat buttons on the contact page open the request form instead of doing
    nothing. On phones the WhatsApp button no longer covers "Request quotation" in the menu.
  - Test site: a browser that gave the password is remembered for 30 days, so the driver app works offline there.
- Review of the driver rewards before the owner's own trial:
  - A driver never pays more points for a reward than the screen showed, and hears when a reward was changed or removed.
  - When the office closes the loyalty program, drivers read that it is paused and that their points are kept.
  - Editing a reward no longer brings back stock that drivers have already chosen.
  - Approving a request that the driver has just called off now says so.
  - The loyalty pages use the same digits everywhere, and explain a correction of zero or a wrong Eid date.
  - The invitation card is hidden while an invitation earns no points.
- Review of customs:
  - A truck with two customs files no longer causes an error on the test site when it reaches the border.
  - A broker no longer sees the number of the سنوية after the file is cleared, as the privacy page promises.
  - Staff can cancel a customs file that was opened at the wrong crossing, and open it again (`docs/RUNBOOK.md` 1.18).
  - Adding the crossing to a load later also opens the files of the trucks already taken.
  - The office is told to withdraw a declaration when a trip is cancelled after it was cleared.
  - The usual clearing time counts from the declaration, also when customs asked for something.
  - Declaration and paper numbers typed in Arabic digits are found by search.
  - A broker reads it when a truck was declared meanwhile with another number, and goes back to the list when a
    file was taken away.
  - The Excel sheet no longer says that a بوجر is included when it has no photo.
  - Sales staff can download a customs file, without the driver's papers.
  - The savings box says what it waits for, and shows a loss correctly in Arabic.
- Registration and the driver app, from the review before testing:
  - A step or photo of a trip was lost when a proxy or a Wi-Fi's sign-in page answered instead of our server,
    or when the phone's clock went back.
  - With a signal but no data, the app showed only a spinner. It now opens with what the phone keeps.
  - Android closes the app while the driver reads the code in WhatsApp. It opens again at the code, not at the
    phone number, and still knows the load they came for.
  - A phone with full or blocked storage, a slow sign-out, and a phone that cannot receive notifications each
    get an answer instead of nothing. The next driver on the same phone no longer sees the last one's number.
  - When no service can read the form's photo, the app says that we have it and asks for the details, instead
    of asking for a better photo again and again.
  - A driver sent back for a new photo can send the file right after it.
  - Staff cannot send back the file of a driver who is on a trip: they could not have reported its steps.
  - The bot says why a file came back, and no longer returns to an old photo that was not read.
- Accounts and access, from the review before testing:
  - A person removed from a merchant's account came back in by themselves when their phone was the
    company's contact phone. Removing them now also clears that phone.
  - Company accounts ask for a new code after 30 days, as the driver app does.
  - A driver our staff put on a load for chosen drivers can give the place up.
  - The bot still knows a merchant who only looked at the driver app.
- Admin and personal data, from the review before testing:
  - Sales staff could publish or hide products, categories and markets with the switches in the lists.
  - Names and notes written by visitors and drivers are plain text in the admin bell and in the quotation
    e-mail. A link typed there used to become a real one.
  - Error logs and Sentry no longer receive ID numbers, phones or sign-in codes.
  - Deleting a driver also removes their news and the addresses for notifications on their phone.
  - Digits typed on an Arabic keyboard are accepted in the phone, ID, plate and chassis fields of the admin.
  - Small grey text in the admin was too pale to read.
  - Server errors when deleting a quotation request that became an order, and when opening a grade whose
    category was deleted. A load or order whose place or product was deleted can be saved again.
  - The drivers of a deleted cargo company no longer look independent.
  - `php artisan sarh:staff <e-mail> --remove` takes out someone who left, and `--reset` helps someone who
    lost the password or the authenticator app (`docs/RUNBOOK.md` 1.6).
- The footer showed the placeholder "+964 7XX XXX XXXX" after the WhatsApp number was
  set in Settings › Sales, because it read only the office phone (Settings › Company).
  The footer, the contact page and the office's structured data now show the office
  phone, else the WhatsApp number (`SiteSettings::publicPhone()`), and no phone line
  at all when neither is set.
- The quote sheet stayed on "Preparing the form" in production, and the other Livewire
  updates from public pages answered 404: with the routes cached (`route:trans:cache`)
  the localized update endpoint was never registered, because `routes/web.php` does not
  run. It is registered in `AppServiceProvider` now. A test caches the routes like
  production, and CI loads the quote form from the built image
  (`scripts/smoke-quote-form.mjs`).
- Livewire updates from public pages (the category filter chips, the quote form) were
  refused with a 404 on a real server: the update endpoint now carries the page's
  locale (`/ar/livewire-…/update`). See ADR 0005.
