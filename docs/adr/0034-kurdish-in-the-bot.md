# ADR 0034: Kurdish in the bot, and a hint to the other languages

- Status: accepted by the owner; the points marked *open* are not confirmed
- Date: 28 December 2026
- Context: a merchant inside Iraq who does not read Arabic could not request bitumen. Iraqi numbers are greeted in Arabic, and the
  welcome named English only. The owner asked for Kurdish and for a hint beside "write English", with the menu left as it is.

## Decisions

- **The three buttons stay.** The last lines of the welcome in Iraq and Syria name English, Kurdish, and the word *Language*, which opens the list.
- **Kurdish is Sorani (`ckb`)**, the written language of Erbil and Sulaymaniyah. The bot follows it when they choose it, write its name, or write
  letters that only Kurdish has here (ە ێ ۆ ڕ ڵ).
- **A list holds ten rows**, so Iraqi numbers see Kurdish after Arabic in place of Thai, and everyone else sees the list as before. The name of
  every language can still be written anywhere.
- **What Kurdish has no text for is said in Arabic**, not in English: the steps of drivers and factories, whose papers are Arabic. A client's
  account and links stay in English, as with the other languages of buyers (ADR 0023).

## Open

- The texts were written by an AI and not checked by a Kurdish speaker.
- Badini, the Kurdish of Duhok, is not offered.
