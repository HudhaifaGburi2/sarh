// Draws a small WebP of every country's flag for the phone field (x-phone-input) from flag-icons (MIT).
// Windows shows no flag emoji, and the SVGs of some flags are over 100 KB. Run: npm run flags
import { mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { chromium } from 'playwright';

const from = 'node_modules/flag-icons/flags/4x3';
const to = 'public/images/flags';
// Shown 24 pixels wide: enough for screens with three pixels to one.
const [width, height] = [72, 54];

const browser = await chromium.launch();
const page = await browser.newPage();
rmSync(to, { recursive: true, force: true });
mkdirSync(to, { recursive: true });

const codes = readdirSync(from).filter((file) => /^[a-z]{2}\.svg$/.test(file)).map((file) => file.slice(0, 2));
let bytes = 0;
for (const code of codes) {
  const webp = await page.evaluate(async ({ svg, width, height }) => {
    const image = new Image();
    image.src = `data:image/svg+xml;base64,${svg}`;
    await image.decode();
    const canvas = Object.assign(document.createElement('canvas'), { width, height });
    canvas.getContext('2d').drawImage(image, 0, 0, width, height);
    return canvas.toDataURL('image/webp', 0.85).split(',')[1];
  }, { svg: readFileSync(`${from}/${code}.svg`).toString('base64'), width, height });
  const file = Buffer.from(webp, 'base64');
  bytes += file.length;
  writeFileSync(`${to}/${code}.webp`, file);
}
await browser.close();
console.log(`flags: ${codes.length}, ${Math.round(bytes / 1024)} KB together`);
