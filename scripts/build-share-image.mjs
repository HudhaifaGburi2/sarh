// Default share images (Open Graph, 1200 × 630) for pages without a photo of their own:
// the horizontal reverse logo on navy, above the horizon rule with its amber sunrise dot.
// Rendered by Chromium so the SVG logo is drawn exactly. Run: npm run share-image
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

const root = new URL('..', import.meta.url).pathname;
const tokens = readFileSync(`${root}resources/css/tokens.css`, 'utf8');
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1200, height: 630 } });

for (const locale of ['ar', 'en']) {
    const logo = readFileSync(`${root}resources/images/logos/horizontal-${locale}-reverse.svg`, 'utf8');
    await page.setContent(`<!doctype html><html><head><style>${tokens}
        html, body { margin: 0; width: 1200px; height: 630px; background: var(--navy-900); overflow: hidden; }
        .stage { position: relative; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 56px; }
        .logo svg { width: 720px; height: auto; display: block; }
        .rule { position: relative; width: 560px; height: 2px; background: color-mix(in srgb, var(--sand-50) 28%, transparent); }
        .rule::after { content: ""; position: absolute; left: 50%; top: 50%; width: 14px; height: 14px; border-radius: 50%; background: var(--amber-500); translate: -50% -50%; }
        .arcs { position: absolute; inset: auto 0 -420px; margin: auto; width: 1400px; height: 700px; border-radius: 50%; border: 2px solid color-mix(in srgb, var(--sand-50) 7%, transparent); left: -100px; }
        .arcs + .arcs { width: 1100px; height: 550px; inset: auto 0 -330px; left: 50px; }
    </style></head><body><div class="stage"><div class="arcs"></div><div class="arcs"></div><div class="logo">${logo}</div><div class="rule"></div></div></body></html>`);
    await page.screenshot({ path: `${root}public/images/og/default-${locale}.png` });
    console.log(`public/images/og/default-${locale}.png`);
}

await browser.close();
