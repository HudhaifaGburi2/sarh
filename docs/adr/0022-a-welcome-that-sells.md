# ADR 0022: A welcome that sells, and the client's language

- Status: accepted by the owner; the points marked *open* are not confirmed
- Date: 25 December 2026
- Context: the owner looked at the bot on a real phone. The form for drivers was in the way of clients, and its name
  said nothing to them. The bot is there to sell; registering drivers is not its main goal. It should follow the
  client's language by itself and sound like a professional company.

## Decisions

- **The price request is the first button.** The welcome says who we are and how to ask for a price. It does not
  mention the form.
- **Only numbers from Iraq and Syria are offered "تسجيل سائق جديد"**, because our drivers come from there
  (`HomeCountry`). Everyone else sees the price request, our team and the other language. A driver from elsewhere
  who comes through the link of a load can still register.
- **A first photo is not read before a yes.** The welcome no longer asks for consent to store and read papers, so the
  bot asks whether the photo is a registration form, and that question asks for the consent. From other countries a
  photo goes to sales.
- **The language is guessed, then followed.** WhatsApp's webhook gives a number and a name, not the language of the
  phone. So the bot uses, in this order: what the person wrote or chose in the chat, the language of their account,
  and the country of the number (Arab countries Arabic, others English). A message in Arabic changes the chat to
  Arabic, and one with a common English word to English. "hi", "ok", product names and numbers change nothing, nor
  do answers to our questions, which are often names in the other alphabet.
- **The language can be changed at any time** by writing "English" or "عربي", or with the button. The bot repeats
  the same step. It is kept on the chat (`whatsapp_conversations.locale`); the language of the account stays.
- **Someone new who asks for a person goes to sales**, not to whoever looks after the drivers.
- **All Arabic texts are plain, professional Arabic** instead of Iraqi dialect, since clients and Syrian drivers read
  them too. This includes the templates. Those already sent to Meta must be sent again (`whatsapp:templates`).

## Open

- Languages other than Arabic and English get English, for example Turkish and Kurdish.
- A number says where it was issued, not where its owner is.
