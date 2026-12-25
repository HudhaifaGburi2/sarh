# ADR 0021: Accounts and sign-in codes from the WhatsApp bot

- Status: accepted by the owner in outline; the points marked *open* are not confirmed
- Date: 25 December 2026
- Context: the owner wants a client who asks for a price in the bot, and a driver who sends their papers, to have an
  account at once, to receive a code on WhatsApp, and to sign in to the website and the driver app with the same
  number. Meta is reported to refuse the template for codes until the company is verified, so no code could be sent.

## Decisions

- **The greeting asks who is writing.** Someone unknown sees the logo and three buttons: driver, price request, staff.
  The form is asked for only after "driver" or after the link of a load.
- **A price request is written in the chat**: product, tons, packing, country, place, a check, company and name. These
  are the fields of the website's form that sales need. `Quote` only collects them, and `SubmitQuote` saves the
  request as it does for the website, with `whatsapp` as its source. A half-written one is forgotten after two hours.
- **Writing from a phone proves it**, as a code does (ADR 0009). So sending the request opens the account
  (`PhoneAccount`) and the company (`MerchantAccount`). Looking around in the bot opens nothing.
- **The code is given in the chat.** It comes by itself with the message that ends a request or a registration, until
  the person has signed in once. After that they write "رمز" or press the button. It works for ten minutes and once,
  and a new one ends the old one. It is never kept in the chat's log. Staff and suspended accounts get none.
- **`SARH_OTP_CHANNEL=chat`**: the pages send nothing. They show a button that opens the bot's chat with the word
  already written, and the bot answers. With `whatsapp`, the pages do this when sending the template fails.
- **Limits.** Codes in the chat: one a minute and five an hour for a phone, counted apart from the pages, so that a
  stranger who types someone's phone there cannot lock them out. They count towards the 500 codes an hour for all.
  Price requests: five a day for a phone, then a person goes on. Answers: 40 in ten minutes for a chat, and 3,000 an
  hour for all chats, which is a ceiling on the cost of an attack.

## Open

- **Meta's rule for codes.** Its page on authentication templates says that an app which offers codes on WhatsApp must
  use such a template. It does not say whether this covers an answer to someone who has just asked in an open chat.
  We read it as allowed, but Meta has not confirmed it. Once the company is verified, change to
  `SARH_OTP_CHANNEL=whatsapp`; the codes in the chat can then be removed in `SignInCode`.
- Someone who reads a client's WhatsApp can sign in as them. The same is true of any code sent there.
- The bot writes Arabic to people it does not know. English follows from the language of their account.
- The numbers of the limits, and the logo card, are our proposals.
