// The pictures the WhatsApp bot sends (public/bot): the company's logo above its first messages, an empty
// information form to print or copy, and how to photograph it. Run after a change: node scripts/build-bot-images.mjs
// Every row name is a string of the paper form; there is never a value on it.
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

const rows = ['الاسم الرباعي واللقب', 'تاريخ الولادة', 'محل الولادة', 'المحافظة', 'المحلة / الزقاق / الدار', 'العنوان / المحافظة / المنطقة / أقرب نقطة دالة',
    'رقم البطاقة التموينية', 'رقم الجنسية أو البطاقة الموحدة', 'جهة إصدار الهوية', 'السجل / الصحيفة إن وجد', 'اسم الأم الثلاثي', 'اسم الزوجة الثلاثي',
    'رقم العجلة مع الحرف والعائدية', 'نوع العجلة', 'لون العجلة', 'موديل العجلة', 'اسم مالك العجلة', 'رقم الشاصي', 'رقم السنوية', 'تاريخ انتهاء السنوية',
    'رقم الهاتف', 'عنوان السكن', 'رقم بطاقة السكن', 'جهة إصدار بطاقة السكن'];
const tokens = readFileSync('resources/css/tokens.css', 'utf8');
const navy = tokens.match(/--navy-900:\s*([^;]+);/)[1];
const token = (name) => tokens.match(new RegExp(`--${name}:\\s*([^;]+);`))[1];
const logo = readFileSync('resources/images/logos/horizontal-ar-reverse.svg', 'utf8').replace(/<\?xml.*?\?>/, '');
// WhatsApp shows the picture above buttons at 1.91 to 1 and cuts the rest.
const card = `<style>body{background:linear-gradient(180deg,${navy} 0%,${token('navy-800')} 100%);height:628px;position:relative;overflow:hidden}
.logo{position:absolute;inset:112px 150px auto}.logo svg{width:100%;height:auto;display:block}.logo svg>rect:first-of-type{fill:none}
p{position:absolute;inset:auto 0 70px;text-align:center;font-size:40px;font-weight:600;color:${token('sand-50')}}
.line{position:absolute;inset:auto 0 0;height:14px;background:${token('amber-500')}}</style><div class="logo">${logo}</div><p>نحو أفقٍ أرحب</p><div class="line"></div>`;
const sheet = (scale) => `<div class="sheet" style="zoom:${scale}"><h1>استمارة معلومات السائق</h1><table>${rows.map((r, i) => `<tr><td>${i + 1}</td><td>${r}</td><td></td></tr>`).join('')}</table></div>`;
const font = (subset, weight) => `@font-face{font-family:Plex;font-weight:${weight};src:url(data:font/woff2;base64,${readFileSync(`resources/fonts/ibm-plex-sans-arabic-${subset}-${weight}-normal.woff2`).toString('base64')})${subset === 'latin' ? ';unicode-range:U+0-FF' : ';unicode-range:U+600-6FF'}}`;
const css = `${[['arabic', 400], ['arabic', 600], ['latin', 400], ['latin', 600]].map((f) => font(...f)).join('')}*{box-sizing:border-box;margin:0}body{font-family:Plex,sans-serif;direction:rtl;color:${navy}}
.sheet{width:1000px;background:white;padding:44px;}h1{font-size:34px;font-weight:600;text-align:center;margin-bottom:22px}table{width:100%;border-collapse:collapse;border:4px double ${navy}}
td{border:1px solid ${navy};padding:0 14px;height:49px;font-size:23px}td:first-child{width:52px;text-align:center}td:nth-child(2){width:44%}`;

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
const shot = async (path, width, height, html) => {
    const page = await browser.newPage({ viewport: { width, height } });
    await page.setContent(`<style>${css}</style>${html}`);
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({ path });
    await page.close();
};
await shot('public/bot/blank-form.png', 1000, 1370, sheet(1));
await shot('public/bot/form-example.png', 1200, 1200, `<style>body{background:${navy};display:grid;place-items:center;height:1200px}.frame{padding:26px;border:10px dashed white;border-radius:34px}</style><div class="frame">${sheet(0.72)}</div>`);
await shot('public/bot/logo.png', 1200, 628, card);
await browser.close();
