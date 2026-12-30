# ADR 0035: Requests by their number, and prices from the admin to the bot

- Status: the owner asked for the number, for tracking by it, and for the price from a template; the choices marked * are ours and not confirmed
- Date: 30 December 2026
- Changes: ADR 0016 (what a merchant sees in the chat), ADR 0027 (what a number typed in the chat does)

## By its number

- The message that ends a request gives its number, `SO-…-O`, with a button "Track request". Whoever writes the number later, in
  small letters, with other digits or without the dashes, gets the same card: what was asked for and its status, or the price.
- The list of requests has a row for each, up to five.
- It is shown to the phone that sent it and to the people of its company. Anyone else is brought to a person, as before.

## The price

- "Send the price" on a request in the admin takes the price per ton, currency, quantity, terms, place, payment, last day and a note, and shows
  the message as the client will read it. Only `SendOffer` writes a price. The request becomes "offer sent".
- The text is a template: Settings › Sales in Arabic and English, `quote.offer` in `lang/{code}/quote.php` for the other languages of
  buyers. It is written in the language of the client's chat. The note is sent as staff type it, in no other language.
- What the client read is kept with the price (`quote_offers.body`): a change of the template changes no price that was sent.
- A price is never edited. A new one is a revision with `-R1`, `-R2` after the number, as in the numbering guide, and the client sees the last.
- * Prices are good for seven days unless staff choose another day. After it the client is told that the price has expired.
- * An order ends it: once the request is an order, no price can be sent for it.
- The order made from the request takes the quantity and the terms of the last price. The price itself is not on the order.

## How it reaches the client

- Chat open (they wrote in the last 24 hours): the whole message, at once and free.
- Chat closed: Meta's template `client_offer_ready`, a paid message without the price. Its button shows the price, and only to that phone or company.
  Meta has to approve it first: `php artisan whatsapp:templates`.
- * They never wrote to the bot, such as someone from the website's form: the bot does not write to a number that nobody proved. The price is saved
  and staff send the same text from their own WhatsApp with one button.
- The request's page lists the prices with what became of each message: sent, delivered, read or failed. A failed one can be sent by hand.

## Open

- The texts of the nine other languages were written by an AI and not checked by native speakers.
- The client answers a price by talking to sales. There is no "accept" button.
