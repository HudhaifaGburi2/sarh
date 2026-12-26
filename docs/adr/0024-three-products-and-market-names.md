# ADR 0024: Three products in the bot, and the market's name for our bitumen

- Status: accepted by the owner; the points marked *open* are not confirmed
- Date: 26 December 2026
- Context: the owner wants the bot to offer three products, bitumen, sulfur and crude oil, in all ten languages. The
  bot listed what the website had published, so with an empty catalogue a client could choose nothing and a driver's file
  said nothing about products. The CEO added that the only bitumen we sell is 60/70, "with its standards", and that
  buyers know it by other names, such as VG 30 in India.

## Decisions

- **`ProductFamily` holds the three.** They are always offered, as buttons to a client and as a list (with "all") to a
  driver. Anything else goes to our team. A category of the website says in the admin which one it holds
  (`product_categories.family`), and its published grades are then asked for after sulfur or crude oil.
- **A driver carries families** (`drivers.carries`), beside single products chosen in the driver app. A load suits them
  by either (`Driver::canCarry()`), so also a grade that is published later. What the app can show is decided there:
  saving in the app removes the families that have published grades and keeps the others.
- **Bitumen is always our 60/70, under the name of the market** (`BitumenGrade`). The client's language and then
  their country decide what comes first; the four names known everywhere are offered to everyone.
- **A name is what the client asks for, never a promise.** The names overlap, but penetration, viscosity and performance
  grades are measured in different ways. The bot says that the offer states which standards the test certificate covers.
- The request keeps the name and standard in its snapshot, and the grade 60/70 of the catalogue when it is published.

## Names

| Offered to | Name | Standard | Range that defines it | Source |
| --- | --- | --- | --- | --- |
| everyone | 60/70 | ASTM D946 | penetration 60 to 70 | [ExxonMobil Egypt](https://www.exxonmobil.com/en-eg/asphalt/pds/af-eg-paving-bitumen-60-70-af), [Jordan, JS 612](https://jopetrol.com.jo/EBV4.0/Root_Storage/AR/EB_Info_Page/مواصفات_الاسفلت_الصلب_1.pdf), [Bangladesh](https://thefinancialexpress.com.bd/trade/govt-set-to-go-for-6070-grade-bitumen-in-road-construction-1531887528) |
| everyone, India first | VG 30 | IS 73 | viscosity at 60 °C 2400 to 3600 P, penetration at least 45 | [IS 73:2013](https://law.resource.org/pub/in/bis/S11/is.73.2013.pdf) |
| everyone, USA first | PG 64-22 | AASHTO M 320 | rheology at pavement temperatures, in steps of 6 °C | [NAPA handbook](https://handbook.asphaltpavement.org/section/3-2-asphalt-binder-grading-systems-and-properties) |
| everyone; Turkey, Europe, South Africa and French first | 50/70 (B 50/70 in Turkish) | EN 12591 | penetration 50 to 70 | [Mobil France](https://www.mobil.com/fr-FR/Asphalt/pds/eu-fr-Paving-Bitumen-EM-Series), [Turkey](https://dergipark.org.tr/tr/download/article-file/76528), [Sasol](https://products.sasol.com/pic/products/home/grades/ZA/5pg-bitumen-5070/index.html) |
| China | A级70号, 70# A | JTG F40 | penetration 60 to 80 | [ExxonMobil China](https://exxonmobil.com/en-cn/asphalt/pds/ap-xx-paving-asphalt-60-70-tpi) for the range; JTG F40 itself was not read |
| Russia and the countries of the standard, Russian | БНД 50/70 | GOST 33133 | penetration 51 to 70 | [GOST 33133-2014](https://meganorm.ru/mega_doc/norm/gost_gosudarstvennyj-standart/2/gost_33133-2014_mezhgosudarstvennyy_standart_dorogi.html) |
| Vietnam | 60/70 | TCVN 7493 | penetration 60 to 70 | [TCVN 7493:2005](https://hethongphapluat.com/tieu-chuan-viet-nam-tcvn-7493-2005-ve-bitum-yeu-cau-ky-thuat-do-bo-khoa-hoc-va-cong-nghe-ban-hanh.html) |
| Thailand | AC 60/70 | TIS 851 | penetration 60 to 70 | [ExxonMobil Thailand](https://exxonmobil.com/en-th/Asphalt/pds/ap-xx-Paving-Asphalt-AC-6070-TIS) |

The CEO's message said "PG 68-22". No such grade exists, because the grades go in steps of 6 °C; the owner chose the standard one, PG 64-22.

## Open

- Which standards our test certificates really cover, and whether these are the four the CEO meant.
- The translations were written by an AI and not checked by native speakers.
- The demo catalogue still has other bitumen grades (`DemoCatalogueSeeder`); they are placeholders.
