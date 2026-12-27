# ADR 0011: The drivers' WhatsApp bot

- Status: accepted by the owner in outline; the points marked *open* are not confirmed
- Date: 23 December 2026
- Context: drivers in Iraq live in WhatsApp and few use apps. The owner asked for a bot for the
  main steps (register, take a load, بوجر, border, delivery), with the driver app for the rest and
  one account for both. This step brings the connection and registration. Loads and trips follow.

## 1. One core, several doors

The bot, the driver app and the admin are doors to the same application actions
(`DriverProfile`, `DriverPapers`, `ReviewDriver`). A flow (`App\WhatsApp\Bot\Flow`) turns a tap, a
text or a photo into one of those calls and the result into one reply. It holds no business rule.
The application does not know the bot: it dispatches events (`DriverPaperRead`,
`DriverReviewed`), and a listener turns them into messages. An architecture test keeps both.

**Where a driver is in registration comes from their file**, not from a step stored with the
chat. So the app and the chat can be used in turn, staff can change the file meanwhile, and an old
button does no harm: the driver is shown where they are now.

## 2. Fixed steps, no free chat

- One thing to do in each message, in Iraqi Arabic, with at most three buttons.
- No language model writes to drivers. It would cost more, and it could promise something.
- **A person is always one tap away**, on the company's own WhatsApp number (owner's decision;
  the number is a setting). Voice messages, the third unclear message, a number that is already
  registered and a suspended account lead there. The admin lists who asked. Staff answer on
  WhatsApp, so there is no second inbox to watch.
- More than three doubts on a form: a better photo is less work than the questions.

## 3. Messages are never lost, never doubled

- A delivery is checked against Meta's signature, saved and answered with 200. The queue does the
  rest. WhatsApp's message id is unique in `message_log`, so a repeated delivery is nothing.
- One worker answers one chat at a time, in the order the driver wrote.
- What we say is saved in the same place first (an outbox) and sent afterwards. A busy Meta is
  asked again, up to five times. `whatsapp:retry` picks up each minute what a dead worker left.
  If the worker died in the second between Meta's yes and our note of it, that message goes out twice.
- News has a key (`dedupe_key`), so approval is told once.

## 4. Cost

Meta charges for each message we send; the driver's are free. One reply for each thing the driver
does. Inside 24 hours of their last message we send a normal reply, after that an approved
template. `message_log` holds category and delivery, which gives the monthly estimate. One chat
gets at most 40 answers in ten minutes.

New loads are the expensive part: a message about one to a closed chat is marketing, four times a
reply. So the free way comes first. *Open: the numbers below, all in Admin › Settings.*

- The text for the drivers' group links to the bot with "I want load 125" written. The driver
  begins, so it costs one reply.
- After two hours, if places are left, `whatsapp:loads` tells ten drivers for each free place, and
  the next ten two hours later. Open chats come first. It stops at 300 paid messages a month, at
  night, and for whoever tapped "stop new loads".
- Only news that changes what a driver does has a template: an offered place, a trip given or
  called off by us, loading confirmed by the manufacturer, loading tomorrow, a paper that is
  missing for a day, and money that was paid. The rest is said when the chat is open.
- A photo is taken for the بوجر or the receipt only when the trip waits for exactly that. Otherwise
  the bot asks which paper it is: a question costs less than an AI reading of the wrong photo.
- Drivers send whole albums. Each photo that needs a question gets its own, as a reply to that photo, and its
  buttons carry a key of the photo. Ten can wait in one chat. A photo is forgotten only once it is saved.
- A form is photographed again only when that can help: it was another paper, or the reader could make nothing of
  it. Any other failure is ours, so staff read the photo and the driver answers the remaining questions.
- Meta's refusals are of three kinds (`GatewayError`): busy, tried again within minutes; ours (token, payment,
  number, template), kept and sent when a person has put it right; and the rest, which end there.
- `needs_person_at` is cleared by staff only ("Done"), never by the next message.

## 5. Privacy

- Sending the photo is the consent; the welcome message says what for, and names the AI provider
  outside Iraq. The version of the text is stored (`consent_version`).
- Texts are encrypted and forgotten after 90 days. Messages that show or ask for personal
  values are not kept at all: the log says only that they were sent.
- A phone silent for six months may belong to someone else: before the file opens, the bot asks
  for the last four digits of the national ID. *Open.*
- A location sent in the chat is kept only during a trip, as in the app (ADR 0014).
- For a company's truck the money goes to the company, so the driver gets no message about it.
- WhatsApp proves the phone, so there is no code. Someone who hides their number shares it with
  WhatsApp's own button; another person's contact card is refused.
- Deleting the driver deletes the chat.

- The pay is shown to an approved driver who opens the load, never in a list, a template or the
  group's text. Names and phones of the sites come with the trip, as in the app.

## 6. WhatsApp is replaceable

`Gateway` has two sides: Meta's Cloud API, directly and without a reseller, and a simulator that
never works in production. The simulator page in the admin goes through the same inbox, flows and
outbox as the real chat.

## 7. Merchants

- A merchant asks where the shipment is, so they get the same bot on the same number. A phone is a
  merchant's when it belongs to a person of the company, or sent a quotation request. WhatsApp proves
  the phone as the code on the website does, so `MerchantAccount::claim()` runs here too.
- They see what the website shows them (ADR 0016): never the driver, our supplier, the pay or the photo
  of the بوجر. The chat only shows. What arrived is confirmed on the website, which needs a form.
- Someone who is a driver and a merchant is asked once which they mean. During a trip the driver comes first.
- News: left, arrived, delivered. Each is a utility message, at most three for each truck and person, only to
  people who wrote to the bot first, and a switch turns them off. They go at any hour (the owner, 27 December
  2026): buyers live in other time zones. Drivers are still not woken at night.
- Meta fetches the receipt from an address that is signed for that photo and works for one hour.
- Merchants who ask for a person reach sales, not the number for drivers.

## 8. Not known yet

- Nothing has been sent through Meta: there was no number when this was built. The request and
  webhook shapes follow Meta's documentation and are tested against a stand-in.
- Sharing a hidden number is new at Meta. Try it with a phone that has a WhatsApp username.
- The prices are from third-party lists. Compare them with the first invoice.
