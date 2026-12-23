// The driver app (resources/views/driver/app.blade.php): sign-in by phone, registration in
// four steps, then the driver's own page. Talks only to /api/v1 (routes/api.php). Reasons
// and limits: docs/adr/0009-phone-login-drivers-and-driver-app.md.

import Alpine from 'alpinejs';

const API = '/api/v1';
const SNAPSHOT = 'sarh.driver.me';
const INSTALL_LATER = 'sarh.driver.install-later';
const STEPS = ['personal', 'truck', 'work', 'photos'];
/** Longest side of a photo sent to us: readable, and light on mobile data. */
const PHOTO_EDGE = 2200;

class ApiError extends Error {
  constructor(status, body = {}) {
    super(body.message ?? '');
    this.status = status;
    this.errors = Object.fromEntries(Object.entries(body.errors ?? {}).map(([field, messages]) => [field, messages[0]]));
  }
}

const cookie = (name) => decodeURIComponent(document.cookie.split('; ').find((part) => part.startsWith(`${name}=`))?.slice(name.length + 1) ?? '');

async function send(method, path, body) {
  const isForm = body instanceof FormData;
  let response;
  try {
    response = await fetch(API + path, {
      method,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Accept-Language': document.documentElement.lang,
        'X-XSRF-TOKEN': cookie('XSRF-TOKEN'),
        ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}),
      },
      body: isForm ? body : body && JSON.stringify(body),
    });
  } catch {
    throw new ApiError(0);
  }

  const data = response.status === 204 ? null : await response.json().catch(() => ({}));
  if (!response.ok) throw new ApiError(response.status, data ?? {});
  return data;
}

/** An app opened after a long time has an old CSRF token: get a new one and try once more. */
async function api(method, path, body) {
  try {
    return await send(method, path, body);
  } catch (error) {
    if (error.status !== 419) throw error;
    await send('GET', '/me').catch(() => {});
    return send(method, path, body);
  }
}

/** Shrinks a photo on the phone. Anything the browser cannot read is sent as it is. */
async function shrink(file) {
  try {
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const scale = Math.min(1, PHOTO_EDGE / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise((resolve) => { canvas.toBlob(resolve, 'image/jpeg', 0.85); });
    return blob && blob.size < file.size ? blob : file;
  } catch {
    return file;
  }
}

/** Kept for opening without internet: what the home page shows, and nothing from the forms. */
const remember = (me) => {
  const { status, reason, available, plate, company } = me;
  localStorage.setItem(SNAPSHOT, JSON.stringify({ status, reason, available, plate, company, name: me.personal.full_name }));
};

const recall = () => {
  try {
    return JSON.parse(localStorage.getItem(SNAPSHOT));
  } catch {
    return null;
  }
};

let installPrompt = null;
window.addEventListener('beforeinstallprompt', (event) => {
  event.preventDefault();
  installPrompt = event;
  window.dispatchEvent(new CustomEvent('install-ready'));
});

Alpine.data('driverApp', (texts) => ({
  view: 'loading', // loading | offline | phone | code | step | home | file
  step: 'personal',
  me: null,
  options: null,
  online: navigator.onLine,
  busy: false,
  errors: {},
  notice: '',
  phone: '',
  sentTo: '',
  code: '',
  wait: 0,
  form: {},
  consent: false,
  uploading: null,
  install: null, // null | prompt | ios

  async init() {
    window.addEventListener('online', () => { this.online = true; this.load(); });
    window.addEventListener('offline', () => { this.online = false; });
    window.addEventListener('install-ready', () => this.offerInstall());
    window.addEventListener('popstate', () => this.fromHash());
    this.offerInstall();
    await this.load();
  },

  async load() {
    try {
      this.receive(await api('GET', '/me'));
      if (['loading', 'offline', 'phone', 'code'].includes(this.view)) this.fromHash();
    } catch (error) {
      if (error.status === 401 || error.status === 403) {
        this.forget();
        if (error.status === 403) this.errors = { phone: error.message };
        return;
      }
      if (this.me) return;
      this.me = recall();
      this.view = this.me ? 'home' : 'offline';
    }
  },

  receive({ data }) {
    this.me = data;
    remember(data);
  },

  forget() {
    localStorage.removeItem(SNAPSHOT);
    this.me = null;
    this.form = {};
    this.code = '';
    this.show(this.view === 'code' ? 'code' : 'phone', true);
  },

  // ---- Moving between screens. The address keeps the place, so the phone's back button works.
  show(view, replace = false) {
    this.view = view;
    this.errors = {};
    const hash = view === 'step' ? `#${this.step}` : view === 'file' ? '#file' : '';
    history[replace ? 'replaceState' : 'pushState'](null, '', location.pathname + hash);
    window.scrollTo(0, 0);
    this.$nextTick(() => document.querySelector(`[data-view="${view}"] h1`)?.focus({ preventScroll: true }));
  },

  fromHash() {
    const place = location.hash.slice(1);
    if (!this.me) {
      if (this.view === 'code') this.show('phone', true);
      return;
    }
    if (place === 'file' && this.me.status === 'approved') this.show('file', true);
    else if (STEPS.includes(place) && this.canOpen(place)) this.openStep(place, true);
    else this.show('home', true);
  },

  canOpen(step) {
    return this.me.editable || (step === 'work' && this.me.status === 'approved');
  },

  /** The first step with something missing, or the last one. */
  resume() {
    if (!this.me.missing) { // the copy kept for opening without internet
      this.notice = texts.offline;
      return;
    }
    const missing = STEPS.find((step) => this.me.missing.includes(step));
    this.openStep(this.me.status === 'rejected' ? 'personal' : missing ?? 'photos');
  },

  async openStep(step, replace = false) {
    await this.run(async () => {
      this.options ??= await api('GET', '/driver/options');
      this.step = step;
      this.form = step === 'photos' ? {} : structuredClone(Alpine.raw(this.me[step]));
      if (step === 'truck') {
        this.form.ownership ??= 'driver';
        this.form.is_heated = this.form.is_heated === null ? '' : String(Number(this.form.is_heated));
      }
      this.show('step', replace);
    });
    if (this.view === 'loading') this.view = 'home';
  },

  back() {
    const previous = STEPS[STEPS.indexOf(this.step) - 1];
    if (!this.me.editable) this.show('file');
    else if (previous) this.openStep(previous);
    else this.show('home');
  },

  get stepNumber() {
    return STEPS.indexOf(this.step) + 1;
  },

  // ---- Requests. One at a time; field errors land beside their field.
  async run(task) {
    if (this.busy) return false;
    this.busy = true;
    this.errors = {};
    this.notice = '';
    try {
      await task();
      return true;
    } catch (error) {
      if (!(error instanceof ApiError)) throw error;
      this.errors = error.errors;
      if (error.status === 0) this.notice = texts.offline;
      else if (error.status === 401) this.forget();
      else if (!Object.keys(error.errors).length) this.notice = error.status === 409 ? error.message : texts.failed;
      if (error.status === 409) this.load();
      this.$nextTick(() => document.querySelector('[aria-invalid="true"]')?.focus());
      return false;
    } finally {
      this.busy = false;
    }
  },

  sendCode() {
    return this.run(async () => {
      const { phone, resend_in: wait } = await api('POST', '/auth/otp', { phone: this.phone });
      this.sentTo = phone;
      this.code = '';
      this.countDown(wait);
      this.show('code');
      this.$nextTick(() => document.getElementById('d-code')?.focus());
    });
  },

  countDown(seconds) {
    clearInterval(this.timer);
    this.wait = seconds;
    this.timer = setInterval(() => { if (--this.wait <= 0) clearInterval(this.timer); }, 1000);
  },

  verify() {
    return this.run(async () => {
      this.receive(await api('POST', '/auth/verify', { phone: this.sentTo, code: this.code }));
      this.show('home', true);
    });
  },

  saveStep() {
    return this.run(async () => {
      this.receive(await api('PUT', `/me/driver/${this.step}`, this.form));
      const next = STEPS[STEPS.indexOf(this.step) + 1];
      this.busy = false;
      if (this.me.editable) await this.openStep(next);
      else this.show('file');
    });
  },

  toggle(list, value) {
    this.form[list] = this.form[list].includes(value) ? this.form[list].filter((item) => item !== value) : [...this.form[list], value];
  },

  hasAll(items) {
    return items.every(({ id }) => this.form.products.includes(id));
  },

  toggleAll(items) {
    const ids = items.map(({ id }) => id);
    const others = this.form.products.filter((id) => !ids.includes(id));
    this.form.products = this.hasAll(items) ? others : [...others, ...ids];
  },

  async upload(name, input) {
    const file = input.files[0];
    input.value = '';
    if (!file || this.busy) return;
    this.uploading = name;
    await this.run(async () => {
      const body = new FormData();
      body.append('file', await shrink(file), 'photo.jpg');
      try {
        this.receive(await api('POST', `/me/driver/documents/${name}`, body));
      } catch (error) {
        if (error instanceof ApiError && error.errors.file) error.errors = { [name]: error.errors.file };
        throw error;
      }
    });
    this.uploading = null;
  },

  submit() {
    return this.run(async () => {
      this.receive(await api('POST', '/me/driver/submit', { consent: this.consent }));
      this.show('home', true);
    });
  },

  setAvailable(available) {
    return this.run(async () => this.receive(await api('PUT', '/me/driver/availability', { available })));
  },

  async signOut() {
    if (await this.run(() => api('POST', '/auth/logout'))) this.forget();
  },

  // ---- Installing: Android asks; on iPhone the driver adds it from the Share menu.
  offerInstall() {
    const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone;
    if (installed || localStorage.getItem(INSTALL_LATER) > Date.now() - 7 * 864e5) return;
    if (installPrompt) this.install = 'prompt';
    else if (/iPhone|iPad/.test(navigator.userAgent)) this.install = 'ios';
  },

  async installNow() {
    await installPrompt?.prompt();
    installPrompt = null;
    this.install = null;
  },

  installLater() {
    localStorage.setItem(INSTALL_LATER, Date.now());
    this.install = null;
  },
}));

Alpine.start();

if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('/driver/sw.js', { scope: '/driver' }).catch(() => {});
}
