# ADR 0027: Numbered quotations and ways back in the bot

- Status: the owner asked for the menu, the number and the way back; the choices marked * are ours and not confirmed
- Date: 26 December 2026
- Changes: ADR 0021 (reference and last message of a request), ADR 0022 (menu of clients abroad)

## Menu

- Numbers from outside Iraq and Syria are offered the quotation and the language. Talking to sales is offered once they have a
  request (`Chat::isOfferedSales()`), in the message that gives its number and in the menu after it.
- * Whoever writes "help", sends a voice message or is not understood three times is still brought to a person. Someone who asks for
  one in words is never refused.
- WhatsApp allows no button beside a link button. The message that ends a client's request therefore keeps its buttons, and the link
  to the account stands in the text. Drivers keep the link button.

## Number

- A request, from the bot or the website, is numbered as the company numbers its offers: `SO-YYYYMMDD-CCC-NNNNNN-O` (`References::offer()`). The serial
  counts for each country and never restarts. When the request becomes an offer or a contract, that document keeps the serial.
- * The last letter is `O`, offer: the numbering guide has no letter for a request, and the offer that follows bears this number.
- The country is that of the phone, proven by WhatsApp. * The prefixes +1 and +7 are shared, and are told apart by the whole number:
  the United States or Canada, Russia or Kazakhstan. * A number of no country, such as a satellite phone, counts for the country of
  delivery.
- * Iraqi and Syrian clients get such a number too, so all requests from the bot are numbered alike.
- The register of offers is a file kept by hand. Settings › Sales holds the last serial used there in each country, and the bot goes on
  after the higher of that and its own count. It begins at 4 for Jordan and 2 for Thailand. The other way round is up to people: before
  giving a number by hand, look at the last one in the admin.

- Changed on 27 December 2026, asked for by the owner after testing the live site: requests from the website's form have the same number and the
  same serials. The country is that of the phone they typed. `QR-` numbers given before stay as they are and the bot still knows
  them. * Spam caught by the form's trap keeps `QR-`, so it takes no serial of the register.
- The bot's answer says where the goods go in a line of its own. The form asks for the client's country beside the place, so for its requests the
  country has its own line: Aqaba is not shown as a place in Iraq.

## Ways back

- "Back" (`quote.back`) forgets the answer to the question before and asks it again; the others are kept. Only questions
  that were asked are gone back to (`asked` in the draft). Before the first there is the main menu.
- "Main menu" (`home`) drops what was begun. What a driver has already sent is in their file and stays.
- The words work everywhere, in the language of the chat and in Arabic and English. They stand in the text where every button or row is
  taken: under the list of ten languages and under the link to a person.
- * Trips and loads get no "Back" beside their steps: a step that was reported is not undone from the chat, and their cards already lead to
  the list of loads.
