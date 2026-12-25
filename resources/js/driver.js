// The driver app (resources/views/driver/app.blade.php): sign-in by phone, a photo of the paper
// form instead of typing, then the driver's own page. Talks only to /api/v1 (routes/api.php).
// Reasons and limits: docs/adr/0009 (the app) and 0010 (reading the papers).

import Alpine from 'alpinejs';
import work from './driver/loads.js';
import loyalty from './driver/loyalty.js';
import news from './driver/news.js';
import { shrink } from './driver/photo.js';
import { read, remove, write } from './driver/store.js';

const API = '/api/v1';
const SNAPSHOT = 'sarh.driver.me';
const CODE_SENT = 'sarh.driver.code-sent';
const INSTALL_LATER = 'sarh.driver.install-later';
const STEPS = ['personal', 'truck', 'work', 'photos'];
const FORM = 'driver_form';
/** How often to ask whether a photo has been read. */
const ASK_AGAIN = 2500;
/** A line that is there but carries nothing: give up and try again later. A photo needs longer. */
const GIVE_UP = 30000;
const GIVE_UP_PHOTO = 5 * 60000;
/** A phone may show bars while nothing gets through: after this long the driver sees what it keeps. */
const PATIENCE = 5000;
/** The rows of the form shown at once; the others are one tap away. */
const MAIN_ROWS = ['full_name', 'birth_date', 'national_id', 'governorate', 'plate_number', 'plate_letter', 'plate_region_code', 'make', 'owner_name', 'registration_expires_on'];
const DIGITS = ['national_id', 'plate_number', 'plate_region_code', 'model_year', 'phone', 'ration_card_no'];
const CODES = ['plate_letter', 'chassis_no', 'registration_no', 'residence_card_no', 'licence_no'];

class ApiError extends Error {
  constructor(status, body = {}) {
    super(body.message ?? '');
    this.status = status;
    this.errors = Object.fromEntries(Object.entries(body.errors ?? {}).map(([field, messages]) => [field, messages[0]]));
  }
}

const cookie = (name) => decodeURIComponent(document.cookie.split('; ').find((part) => part.startsWith(`${name}=`))?.slice(name.length + 1) ?? '');

async function send(method, path, body, headers = {}) {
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
        ...headers,
      },
      body: isForm ? body : body && JSON.stringify(body),
      signal: AbortSignal.timeout?.(isForm ? GIVE_UP_PHOTO : GIVE_UP),
    });
  } catch {
    throw new ApiError(0);
  }

  if (response.status === 204) return null;
  const data = await response.json().catch(() => null);
  // Our API always answers in JSON. Anything else is a Wi-Fi's sign-in page, a proxy without its server or an answer
  // cut off: we were not reached. Only a photo too big for the web server is refused before it gets to us.
  if (data === null && response.status !== 413) throw new ApiError(0);
  if (!response.ok) throw new ApiError(response.status, data ?? {});
  return data;
}

/** An app opened after a long time has an old CSRF token: get a new one and try once more. */
async function api(method, path, body, headers) {
  try {
    return await send(method, path, body, headers);
  } catch (error) {
    if (error.status !== 419) throw error;
    await send('GET', '/me').catch(() => {});
    return send(method, path, body, headers);
  }
}

/** Kept for opening without internet: what the home page shows, and nothing from the forms. */
const remember = (me) => {
  const { key, status, reason, available, plate, company } = me;
  write(SNAPSHOT, JSON.stringify({ key, status, reason, available, plate, company, name: me.personal.full_name }));
};

const recall = (key = SNAPSHOT) => {
  try {
    return JSON.parse(read(key));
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

Alpine.data('driverApp', (texts, labels) => ({
  ...work(api, texts),
  ...news(api, texts),
  ...loyalty(api, texts),
  labels,
  view: 'loading', // loading | offline | phone | code | paper | step | home | load | trip | pay | file | news | points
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
  wasSent: true, // false: the driver takes the code from the bot's chat
  wait: 0,
  form: {},
  payForm: null, // open while the driver chooses how to be paid
  answers: {}, // by paper: what stands in the fields we ask about
  editing: {}, // by paper: rows the driver chose to change
  uploading: null,
  install: null, // null | prompt | ios

  async init() {
    window.addEventListener('online', () => { this.online = true; this.load(); });
    window.addEventListener('offline', () => { this.online = false; });
    window.addEventListener('install-ready', () => this.offerInstall());
    window.addEventListener('popstate', () => this.fromHash());
    this.offerInstall();
    this.watchWork();
    this.watchNews();
    this.watchInvite();
    await this.load();
    await this.offerPush();
  },

  async load() {
    const known = read(SNAPSHOT) !== null;
    const late = setTimeout(() => this.showKept(), PATIENCE);
    try {
      const me = await api('GET', '/me');
      clearTimeout(late);
      this.online = true;
      this.receive(me);
      await this.recallWaiting();
      if (['loading', 'offline', 'phone', 'code'].includes(this.view)) this.fromHash();
      await this.refreshWork();
    } catch (error) {
      clearTimeout(late);
      if (error.status === 401 || (error.status === 403 && error.message)) {
        this.online = true;
        this.forget();
        if (error.status === 403) this.errors = { phone: error.message };
        else if (known) this.notice = texts.signedOut;
        return;
      }
      await this.showKept();
      this.watch();
    }
  },

  /** We were not reached, or not yet: what the phone keeps, and a line that says so. */
  async showKept() {
    this.online = false;
    if (this.me) return;
    this.me = recall();
    await this.recallTrip();
    if (['loading', 'offline'].includes(this.view)) this.view = !this.me ? 'offline' : this.trip ? 'trip' : 'home';
  },

  receive({ data }) {
    Object.entries(data.readings).forEach(([paper, { id, status, fields }]) => {
      const before = this.reading(paper);
      if (status !== 'check' || (before?.id === id && before.status === status)) return;
      this.answers[paper] = Object.fromEntries(fields.map(({ name, value }) => [name, value]));
      this.editing[paper] = [];
    });
    this.me = data;
    remember(data);
    this.watch();
  },

  /** While a photo is being read, asks for the answer until it is there. */
  watch() {
    clearTimeout(this.asking);
    if (Object.values(this.me?.readings ?? {}).some(({ status }) => status === 'queued')) {
      this.asking = setTimeout(() => this.load(), ASK_AGAIN);
    }
  },

  forget() {
    remove(SNAPSHOT);
    clearTimeout(this.asking);
    this.me = null;
    this.forgetWork();
    this.answers = {};
    this.form = {};
    this.code = '';
    this.show(this.view === 'code' || this.recallCode() ? 'code' : 'phone', true);
  },

  /** While the driver reads the code in WhatsApp, a small phone closes the app: back to where they were. */
  recallCode() {
    const sent = ['loading', 'offline'].includes(this.view) ? recall(CODE_SENT) : null;
    if (!(sent?.until > Date.now())) return false;
    this.sentTo = sent.phone;
    this.wasSent = sent.sent !== false;
    this.wanted ||= sent.wanted;
    this.countDown(Math.ceil((sent.again - Date.now()) / 1000));
    return true;
  },

  // ---- Moving between screens. The address keeps the place, so the phone's back button works.
  show(view, replace = false) {
    this.view = view;
    if (view !== 'code') remove(CODE_SENT);
    this.errors = {};
    this.sure = '';
    this.payForm = null;
    const hash = view === 'step' ? `#${this.step}` : view === 'load' ? `#load-${this.open.number}` : ['file', 'news', 'paper', 'pay', 'points', 'trip'].includes(view) ? `#${view}` : '';
    history[replace ? 'replaceState' : 'pushState'](null, '', location.pathname + hash);
    window.scrollTo(0, 0);
    this.readOut();
  },

  /** A screen reader goes on from the heading: a new screen, or how the trip stands now. */
  readOut() {
    this.$nextTick(() => document.querySelector(`[data-view="${this.view}"] h1`)?.focus({ preventScroll: true }));
  },

  fromHash() {
    const place = location.hash.slice(1);
    if (!this.me) {
      if (this.view === 'code') this.show('phone', true);
      return;
    }
    if (['file', 'news', 'pay', 'trip'].includes(place) && this.hasWork()) this.openTab(place, true);
    else if (place === 'points' && this.me.loyalty) this.openTab(place, true);
    else if (this.linkedLoad(location.hash)) this.openLoad(this.linkedLoad(location.hash), true);
    else if (STEPS.includes(place) && this.canOpen(place)) this.openStep(place, true);
    else this.show(this.needsPaper() ? 'paper' : 'home', true);
  },

  /** The form comes first: no photo yet, being read, to be checked, or not read and not typed. */
  needsPaper() {
    if (this.me.status !== 'draft' || !this.me.documents) return false;
    const status = this.reading(FORM)?.status;
    return !this.me.documents[FORM] || ['queued', 'check'].includes(status) || (status === 'failed' && this.me.missing.includes('personal'));
  },

  canOpen(step) {
    return this.me.editable || (step === 'work' && this.me.status === 'approved');
  },

  /** The first step with something missing. With nothing missing the last one, or the first for a file sent back. */
  resume(ready = this.me.status === 'rejected' ? 'personal' : 'photos') {
    if (!this.me.missing) { // the copy kept for opening without internet
      this.notice = texts.offline;
      return;
    }
    if (this.needsPaper() || ['queued', 'check'].includes(this.reading(FORM)?.status)) {
      this.show('paper');
      return;
    }
    const missing = STEPS.find((step) => this.me.missing.includes(step));
    return this.openStep(missing ?? ready);
  },

  async openStep(step, replace = false) {
    await this.run(async () => {
      this.options ??= await api('GET', '/driver/options');
      this.step = step;
      this.form = step === 'photos' ? {} : structuredClone(Alpine.raw(this.me[step]));
      if (step === 'truck') {
        this.form.ownership ??= 'driver';
        this.form.is_heated = this.form.is_heated === null ? '' : String(Number(this.form.is_heated));
        if (!this.isIraqi()) this.writePlate();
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
      else if (!Object.keys(error.errors).length) this.notice = [404, 409].includes(error.status) && error.message ? error.message : texts.failed;
      if (this.notice) window.scrollTo(0, 0);
      if (error.status === 409) this.load();
      this.$nextTick(() => document.querySelector('[aria-invalid="true"]')?.focus());
      return false;
    } finally {
      this.busy = false;
    }
  },

  sendCode() {
    return this.run(async () => {
      const { phone, sent, resend_in: wait, expires_in: lasts } = await api('POST', '/auth/otp', { phone: this.phone || this.sentTo });
      write(CODE_SENT, JSON.stringify({ phone, sent, until: Date.now() + lasts * 1000, again: Date.now() + wait * 1000, wanted: this.wanted }));
      this.sentTo = phone;
      this.wasSent = sent;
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
      this.receive(await api('POST', '/auth/verify', { phone: this.sentTo, code: this.code, ...this.invitedBy() }));
      this.forgetInvite();
      this.show(this.needsPaper() ? 'paper' : 'home', true);
    }).then(async (signedIn) => {
      if (!signedIn) return;
      await this.recallWaiting();
      if (!this.openWanted()) await this.refreshWork();
      await this.offerPush();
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

  // ---- How the driver wants to be paid
  editPay() {
    this.errors = {};
    this.payForm = { method: this.me.pay.method ?? '', account: '' };
  },

  savePay() {
    return this.run(async () => {
      this.receive(await api('PUT', '/me/driver/pay', this.payForm));
      this.payForm = null;
    });
  },

  // ---- Iraqi or Syrian: other numbers on the papers, and another truck
  isIraqi() {
    return this.me.country === 'IRQ';
  },

  saveCountry(country) {
    if (this.me.country === country) return;
    this.run(async () => this.receive(await api('PUT', '/me/driver/country', { country })));
  },

  /** A Syrian plate is one field, typed as it is written: 123456_81. */
  writePlate() {
    const { plate_number: number, plate_letter: letter, plate_region_code: region } = this.form;
    this.form.plate_number = number && `${letter ?? ''}${number}${region ? `_${region}` : ''}`;
    delete this.form.plate_letter;
    delete this.form.plate_region_code;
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
      if (name === FORM) body.append('consent', '1'); // the button says "I agree"
      try {
        this.receive(await api('POST', `/me/driver/documents/${name}`, body));
      } catch (error) {
        if (error instanceof ApiError && error.errors.file) error.errors = { [name]: error.errors.file };
        throw error;
      }
      if (name === FORM && this.reading(FORM)) this.show('paper', this.view === 'paper');
      else if (name === FORM) await this.goOn();
    });
    this.uploading = null;
  },

  // ---- A paper read from a photo: we ask only about the rows that are missing or look wrong.
  reading(paper) {
    return this.me?.readings?.[paper];
  },

  kind(name) {
    if (name === 'governorate') return name;
    if (name === 'birth_date' || name.endsWith('_expires_on')) return 'date';
    if (DIGITS.includes(name)) return 'digits';
    return CODES.includes(name) ? 'code' : 'text';
  },

  isDate: (value) => /^\d{4}-\d{2}-\d{2}$/.test(value),

  asked(paper) {
    return (this.reading(paper)?.fields ?? []).filter(({ name, problem }) => problem || this.editing[paper]?.includes(name));
  },

  readRows(group) {
    const asked = this.asked(FORM);
    return (this.reading(FORM)?.fields ?? []).filter((field) => !asked.includes(field) && MAIN_ROWS.includes(field.name) === (group === 'main')
      && (field.value || group === 'rest'));
  },

  shown({ name, value }) {
    if (name === 'governorate') return labels.governorates[value] ?? value;
    return value || '—';
  },

  problem({ name, problem }) {
    return this.errors[name] ?? problem;
  },

  edit(paper, name) {
    this.editing[paper].push(name);
    this.$nextTick(() => document.getElementById(`q-${name}`)?.focus());
  },

  async confirmPaper(paper) {
    const values = Object.fromEntries(this.asked(paper).map(({ name }) => [name, this.answers[paper][name]]));
    const saved = await this.run(async () => {
      this.receive(await api('PUT', `/me/driver/readings/${paper}`, { values }));
      if (paper === FORM) await this.goOn();
    });
    if (!saved && this.reading(paper)?.status === 'check') {
      this.editing[paper].push(...Object.keys(this.errors).filter((name) => !this.editing[paper].includes(name)));
      this.$nextTick(() => document.querySelector('[data-question] [aria-invalid="true"]')?.focus());
    }
  },

  /** On to what the paper does not say. */
  async goOn() {
    this.busy = false;
    await this.resume('photos');
  },

  /** After sending, while there is still room for a photo or the licence has a question. */
  canAddLater() {
    return !!this.me.can_add?.length || Object.keys(this.me.readings ?? {}).length > 0;
  },

  submit() {
    return this.run(async () => {
      this.receive(await api('POST', '/me/driver/submit'));
      this.show('home', true);
    });
  },

  setAvailable(available) {
    return this.run(async () => this.receive(await api('PUT', '/me/driver/availability', { available })));
  },

  async signOut() {
    if (this.waiting.length) {
      await this.sendForAWhile();
      if (this.waiting.length) {
        this.notice = texts.unsent;
        window.scrollTo(0, 0);
        return;
      }
    }
    const left = await this.run(async () => {
      await this.stopRinging();
      await api('POST', '/auth/logout');
    });
    if (!left) return;
    this.phone = this.sentTo = ''; // the next driver on this phone does not read it
    this.forget();
  },

  // ---- Installing: Android asks; on iPhone the driver adds it from the Share menu.
  offerInstall() {
    const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone;
    if (installed || read(INSTALL_LATER) > Date.now() - 7 * 864e5) return;
    if (installPrompt) this.install = 'prompt';
    else if (/iPhone|iPad/.test(navigator.userAgent)) this.install = 'ios';
  },

  async installNow() {
    await installPrompt?.prompt();
    installPrompt = null;
    this.install = null;
  },

  installLater() {
    write(INSTALL_LATER, Date.now());
    this.install = null;
  },
}));

Alpine.start();

if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('/driver/sw.js', { scope: '/driver' }).catch(() => {});
}
