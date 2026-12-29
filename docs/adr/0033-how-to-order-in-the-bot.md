# ADR 0033: "How to order" in the bot

- Status: the owner asked for a guide video in every language of the bot, linked to the website; the choices marked * are ours and not confirmed
- Date: 27 December 2026
- Changes: ADR 0022 and ADR 0027 (menu of clients abroad)

## Decision

- "How to order" (`guide.order`, `Bot\Guide`) answers with one message: the video in the client's language, the same steps in words, and the
  address of the products on the website. The site has Arabic and English, so the other languages lead to the English page.
- WhatsApp allows no link button beside other buttons. * The buttons are "Request a quote", the language and the main menu, because a
  request is what the video is for, and the address stands in the text.
- * Clients abroad have it as the second button of the welcome. Iraqi and Syrian numbers already have three buttons, so there it is a word to
  write, like the other language. The words work for every client, but not in the middle of a request.
- There is one video for each of `Language::ALL`, uploaded in Settings › WhatsApp bot. Replacing one needs no release, and deletes the old file.
- * A language without a video shows the English one and says that it is in English. Arabic and Kurdish show the written steps alone, and so does
  everyone while there is no video at all. The button therefore works before the first upload.
- WhatsApp plays MP4 with H.264 and AAC up to 16 MB
  ([Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/media)). A larger file, another
  format or another codec is refused at the upload, with the reason.
- A video whose file is gone is not sent, because WhatsApp refuses the whole message. `sarh:files` and the dashboard count it as missing.

## Limits

- WhatsApp fetches the video from our site. It was tried in the test chat, not yet on a real phone.
- The steps are written in `lang/*/bot.php`: when the questions of a request change, they and the videos change too.
