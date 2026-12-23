// The driver app's service worker (App\Http\Controllers\Driver\DriverAppController).
// Keeps the app's page, script, styles and fonts, so it opens without internet. It never
// touches /api: what we know about the driver is not stored here.
const CACHE = 'sarh-driver-{{ $version }}';
const FILES = {!! json_encode(array_values($files), JSON_UNESCAPED_SLASHES) !!};
const PAGE_WAIT = 4000;

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(FILES)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(caches.keys()
    .then((names) => Promise.all(names.filter((name) => name.startsWith('sarh-driver-') && name !== CACHE).map((name) => caches.delete(name))))
    .then(() => self.clients.claim()));
});

// The newest page when the network answers in time, else the saved one.
async function page(request) {
  const saved = await caches.match(new URL(request.url).pathname);
  try {
    const response = await fetch(request, saved ? { signal: AbortSignal.timeout(PAGE_WAIT) } : {});
    return response.status >= 500 && saved ? saved : response;
  } catch (error) {
    if (saved) return saved;
    throw error;
  }
}

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== self.location.origin) return;

  if (request.mode === 'navigate') event.respondWith(page(request));
  else if (FILES.includes(url.pathname)) event.respondWith(caches.match(url.pathname).then((saved) => saved ?? fetch(request)));
});
