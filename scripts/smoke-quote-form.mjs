// Loads the quote form the way the quote sheet does: the page first, then Livewire's lazy
// load of the form. Run against a production image (CI) or a live site, because only those
// cache their routes (route:trans:cache): a 404 there leaves the sheet on "Preparing the form".
//
//   node scripts/smoke-quote-form.mjs http://127.0.0.1:8080
//   node scripts/smoke-quote-form.mjs https://staging.example.com ar

const base = (process.argv[2] ?? 'http://127.0.0.1:8080').replace(/\/$/, '');
const locales = process.argv.length > 3 ? process.argv.slice(3) : ['ar', 'en'];

const unescape = (value) => value
  .replaceAll('&quot;', '"').replaceAll('&#039;', "'").replaceAll('&#39;', "'")
  .replaceAll('&lt;', '<').replaceAll('&gt;', '>').replaceAll('&amp;', '&');

function fail(locale, message) {
  console.error(`/${locale}: ${message}`);
  process.exit(1);
}

for (const locale of locales) {
  const page = await fetch(`${base}/${locale}`, { redirect: 'manual' });
  if (page.status !== 200) fail(locale, `the page answered ${page.status}`);

  const html = await page.text();
  const cookies = page.headers.getSetCookie().map((cookie) => cookie.split(';')[0]).join('; ');
  const config = html.match(/livewireScriptConfig = (\{.*?\});/)?.[1];
  const form = html.match(/<div[^>]*wire:name="quote-form"[^>]*>/)?.[0];
  if (!config || !form) fail(locale, 'no Livewire config or quote form on the page');

  const { csrf, uri } = JSON.parse(config);
  const path = new URL(uri).pathname;
  if (!path.startsWith(`/${locale}/livewire-`)) {
    fail(locale, `Livewire updates go to ${path}, not under the page locale`);
  }

  const snapshot = unescape(form.match(/wire:snapshot="([^"]*)"/)?.[1] ?? '');
  const lazy = unescape(form.match(/__lazyLoad\(([^)]*)\)/)?.[1] ?? '').replace(/^'|'$/g, '');

  const response = await fetch(base + path, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-Livewire': '1', Cookie: cookies },
    body: JSON.stringify({
      _token: csrf,
      components: [{ snapshot, updates: {}, calls: [{ method: '__lazyLoad', params: [lazy], metadata: {} }] }],
    }),
  });
  if (response.status !== 200) fail(locale, `the quote form's lazy load answered ${response.status}`);

  const loaded = (await response.json()).components?.[0]?.effects?.html ?? '';
  if (!loaded.includes('id="f-phone"')) fail(locale, 'the lazy load returned no quote form');

  console.log(`/${locale}: the quote form loads through ${path}`);
}
