# ADR 0023: The buyers' languages in the bot

- Status: accepted by the owner; the points marked *open* are not confirmed
- Date: 26 December 2026
- Context: the owner wants the bot to speak the languages of the countries that buy bitumen and sulfur from Iraq, named
  China, India and Thailand, and asked for a look at the market for the others. Clients abroad should still be
  greeted in English, and see the other languages when they press the button.

## Which languages

A list in WhatsApp holds ten rows, so there are eight beside English and Arabic. Values are imports from Iraq as the
buying countries report them (World Bank WITS, HS 271320 and 2503), and Volza where a country reports nothing.

| Language | Why |
| --- | --- |
| Hindi | India, the largest buyer of bitumen ($761M in 2025) and the second of sulfur |
| Turkish | Turkey, second in bitumen ($395M in 2025) |
| Chinese | China, third in bitumen ($149M in 2025) and first in sulfur |
| Vietnamese | Vietnam, $78M of bitumen in 2023 |
| Bengali | Bangladesh, 230 bulk shipments of bitumen on Volza |
| Russian | shared business language of Georgia, Uzbekistan and Armenia |
| French | both Congos, Morocco and other buyers in Africa |
| Thai | small in the data, but named by the owner |

Arabic serves Oman, the Emirates and Egypt; English serves South Africa and Nigeria.

## Decisions

- **English first.** The number's country never chooses one of the eight. A client gets one by choosing it in the list,
  by its name, or by writing in it (`Language::SIGNS`).
- **Only what a buyer reads is translated**: welcome, price request, account and code, shipments, reaching our team.
  Drivers, staff, the website and the templates stay in Arabic and English. A text that is missing is said in English.
- **The application stays in English meanwhile.** `Language::speak()` changes the locale of the texts only. So links,
  names of products and packing, and the locale kept with an account or a request are always Arabic or English.
- **The message a client sends to our team when they press the button stays in English**, so that sales can read it.
  Staff see the language of each chat in the admin.
- Numbers and names of countries are understood as they write them ("５００吨", "भारत").

## Open

- The translations were written by an AI and not checked by native speakers.
- News of trucks more than 24 hours after a client's last message is a template, and those are in English for them.
- The website in these languages is a separate question.
