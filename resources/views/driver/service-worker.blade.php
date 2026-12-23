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

// The newest page when all of it arrives in time, else the saved one: a page cut off halfway would
// not open. A 404 is the proxy in front of us while a new release starts.
async function page(request) {
  const saved = await caches.match(new URL(request.url).pathname);
  if (!saved) return fetch(request);
  try {
    const response = await fetch(request, { signal: AbortSignal.timeout(PAGE_WAIT) });
    if (response.status >= 500 || response.status === 404) return saved;
    return response.ok ? new Response(await response.blob(), { status: response.status, headers: response.headers }) : response;
  } catch {
    return saved;
  }
}

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== self.location.origin) return;

  if (request.mode === 'navigate') event.respondWith(page(request));
  else if (FILES.includes(url.pathname)) event.respondWith(caches.match(url.pathname).then((saved) => saved ?? fetch(request)));
});

// ---- News (App\Notifications\DriverNews), also when the app is closed.
const WAITING = {!! json_encode($waiting, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!};
const screens = () => self.clients.matchAll({ type: 'window', includeUncontrolled: true })
  .then((all) => all.filter(({ url }) => new URL(url).pathname.startsWith('/driver')));

self.addEventListener('push', (event) => {
  const { title, ...options } = event.data.json();
  event.waitUntil(Promise.all([
    self.registration.showNotification(title, options),
    screens().then((all) => all.forEach((screen) => screen.postMessage({ news: true }))),
  ]));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const { path } = event.notification.data;
  event.waitUntil(screens().then(async ([screen]) => {
    if (!screen) return self.clients.openWindow(path);
    await screen.focus();
    return screen.postMessage({ go: new URL(path, self.location.origin).hash });
  }));
});

// The internet is back and the driver has steps we never received (resources/js/driver/outbox.js).
// An open app sends them; else the driver is asked to open it.
self.addEventListener('sync', (event) => {
  if (!event.tag.startsWith('outbox-')) return;
  event.waitUntil(screens().then((all) => {
    if (all.length) return all.forEach((screen) => screen.postMessage({ online: true }));
    if (Notification.permission !== 'granted') return undefined;
    const { title, ...options } = WAITING[event.tag.slice(7)] ?? WAITING.ar;
    return self.registration.showNotification(title, options);
  }));
});
