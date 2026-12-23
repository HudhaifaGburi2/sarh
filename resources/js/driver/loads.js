// The loads a driver can take and the trip they are on: part of the driver app (../driver.js).
// Rules live on the server (App\Loads, App\Shipments); here are only screens and buttons.

import { shrink } from './photo.js';

/** The trip is kept on the phone: the driver needs its address and numbers without internet. */
const TRIP = 'sarh.driver.trip';
const REFRESH = 60000;
const ASK_AGAIN = 3000;
/** While the app is open on a trip: not oftener than this. After a step always. */
const PLACE_AGAIN = 15 * 60000;
const LINK = /^#load-(\d+)$/;

const newKey = () => crypto.randomUUID?.() ?? Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');

const saved = () => {
  try {
    return JSON.parse(localStorage.getItem(TRIP)) ?? null;
  } catch {
    return null;
  }
};

export default (api, texts) => ({
  loads: null, // null until we have asked
  open: {}, // the load on the screen
  trip: null,
  history: null, // trips behind them with their pay; null until we have asked
  thanks: false, // just delivered
  sure: '', // 'take' or 'leave' while we ask "are you sure?"
  wanted: '', // the load of a shared link, kept while the driver signs in
  pressed: {}, // by request: its Idempotency-Key until we have the answer

  watchWork() {
    this.wanted = LINK.test(location.hash) ? location.hash : '';
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') this.load(); });
    setInterval(() => {
      if (document.visibilityState === 'visible' && this.online && !this.busy && ['home', 'load', 'trip', 'pay'].includes(this.view)) this.refreshWork();
    }, REFRESH);
  },

  hasWork() {
    return this.me?.status === 'approved';
  },

  async refreshWork() {
    if (!this.hasWork()) return;
    try {
      const [loads, trip] = await Promise.all([api('GET', '/loads'), api('GET', '/me/trip')]);
      this.loads = loads.data;
      this.keepTrip(trip.data);
      this.pressed = {}; // what we now show is true, so the next press is a new one
      if (this.view === 'load') this.open = (await api('GET', `/loads/${this.open.number}`)).data;
      if (this.view === 'pay') this.history = await api('GET', '/me/trips');
      this.sayWhere();
    } catch (error) {
      if (error.status === 401) this.forget();
      else if (this.loads === null && error.status) this.notice = texts.failed;
    }
  },

  keepTrip(trip) {
    this.trip = trip;
    if (trip) localStorage.setItem(TRIP, JSON.stringify(trip));
    else localStorage.removeItem(TRIP);
    this.watchTrip();
  },

  /** While the photo of بوجر is being read: the driver may have to take it again, and should hear it before driving off. */
  watchTrip() {
    clearTimeout(this.askingTrip);
    if (this.trip?.certificate?.state !== 'reading') return;
    this.askingTrip = setTimeout(() => (this.busy ? this.watchTrip() : this.refreshWork()), ASK_AGAIN);
  },

  recallTrip() {
    this.trip = saved();
  },

  forgetWork() {
    this.keepTrip(null);
    this.loads = null;
    this.history = null;
    this.open = {};
  },

  async openTab(tab, replace = false) {
    this.thanks = false;
    this.show(tab, replace);
    if (tab === 'pay') await this.refreshWork();
  },

  /** A shared link opens its load, also after signing in. */
  openWanted() {
    if (!this.wanted || !this.hasWork()) return false;
    const [, number] = this.wanted.match(LINK);
    this.wanted = '';
    this.openLoad(Number(number), true);
    return true;
  },

  linkedLoad(hash) {
    return this.hasWork() ? Number(hash.match(LINK)?.[1] ?? 0) : 0;
  },

  /** Shows what the list already knows at once, then the newest. */
  async openLoad(number, replace = false) {
    this.wanted = '';
    this.sure = '';
    this.open = this.loads?.find((load) => load.number === number) ?? { number };
    if (this.open.product) this.show('load', replace);
    const found = await this.run(async () => { this.open = (await api('GET', `/loads/${number}`)).data; });
    if (found && this.view !== 'load') this.show('load', replace);
    if (!found && !this.open.product && this.me) this.leaveScreen();
  },

  leaveScreen() {
    const { notice } = this;
    this.show('home', true);
    this.notice = notice;
  },

  /** One press is one request, also when its answer is lost and the driver presses again. */
  async press(method, path, body) {
    const press = `${method} ${path} ${body?.step ?? ''}`;
    this.pressed[press] ??= newKey();
    try {
      const { data } = await api(method, path, body, { 'Idempotency-Key': this.pressed[press] });
      delete this.pressed[press];
      return data;
    } catch (error) {
      if (error.status > 0 && error.status < 500) delete this.pressed[press];
      throw error;
    }
  },

  async take() {
    const taken = await this.run(async () => {
      this.keepTrip(await this.press('POST', `/loads/${this.open.number}/place`));
      this.show('trip', true);
    });
    this.sure = '';
    if (taken) this.refreshWork();
  },

  async waitForPlace() {
    await this.run(async () => { this.open = await this.press('POST', `/loads/${this.open.number}/wait`); });
  },

  /** Stops waiting, or turns down a place we offered. */
  async stopWaiting() {
    if (await this.run(async () => { this.open = await this.press('DELETE', `/loads/${this.open.number}/place`); })) this.refreshWork();
  },

  async becomeAvailable() {
    await this.setAvailable(true);
    this.refreshWork();
  },

  report() {
    return this.run(async () => {
      const { tracking_no: tracking, next } = this.trip;
      this.keepTrip(await this.press('POST', `/me/trips/${tracking}/steps`, { step: next.value, at: new Date().toISOString() }));
      window.scrollTo(0, 0);
      this.sendPlace(tracking);
    });
  },

  async deliveredWithoutReceipt() {
    const { tracking_no: tracking } = this.trip;
    await this.run(async () => {
      await this.press('POST', `/me/trips/${tracking}/steps`, { step: 'delivered', at: new Date().toISOString() });
      this.delivered(tracking);
    });
    this.sure = '';
  },

  /** The trip is over: on to the pay, where a missing or poor receipt can still be sent. */
  delivered(tracking) {
    this.sendPlace(tracking);
    this.keepTrip(null);
    this.openTab('pay', true);
    this.thanks = true;
  },

  /** Where the truck is. In nobody's way: no place, no permission or no network is no error. */
  sendPlace(tracking) {
    this.placeSent = Date.now();
    navigator.geolocation?.getCurrentPosition(
      ({ coords, timestamp }) => api('POST', `/me/trips/${tracking}/position`, {
        latitude: coords.latitude, longitude: coords.longitude, accuracy: coords.accuracy, at: new Date(timestamp).toISOString(),
      }).catch(() => {}),
      () => {},
      { enableHighAccuracy: true, timeout: 30000, maximumAge: 60000 },
    );
  },

  /** Between two steps, only when the driver has allowed it before: this never asks. */
  async sayWhere() {
    if (!this.trip?.locate || Date.now() - (this.placeSent ?? 0) < PLACE_AGAIN) return;
    const permission = await navigator.permissions?.query({ name: 'geolocation' }).catch(() => null);
    if (permission?.state === 'granted' && this.trip) this.sendPlace(this.trip.tracking_no);
  },

  /** بوجر at the loading site, which is read afterwards, or the customer's receipt, which ends the trip. */
  async sendPaper(paper, input, tracking = this.trip.tracking_no) {
    const file = input.files[0];
    input.value = '';
    if (!file || this.busy) return;
    this.uploading = paper;
    await this.run(async () => {
      const body = new FormData();
      body.append('file', await shrink(file), 'photo.jpg');
      body.append('at', new Date().toISOString());
      const trip = await this.press('POST', `/me/trips/${tracking}/papers/${paper}`, body);
      if (tracking !== this.trip?.tracking_no) this.history = await api('GET', '/me/trips');
      else if (paper === 'receipt') this.delivered(tracking);
      else this.keepTrip(trip);
      if (tracking === this.trip?.tracking_no) window.scrollTo(0, 0);
    });
    this.uploading = null;
  },

  async leaveTrip() {
    const left = await this.run(async () => {
      await this.press('DELETE', `/loads/${this.trip.load}/place`);
      this.keepTrip(null);
      this.show('home', true);
    });
    this.sure = '';
    if (left) this.refreshWork();
  },

  /** Without a live place, so they may take one or wait. An offer that ran out is not one. */
  hasNoPlace(load) {
    return !load.place || load.place.status === 'expired';
  },

  /** How a load stands for this driver (resources/views/driver/partials/chip.blade.php). */
  chip(load) {
    if (load.place && load.place.status !== 'expired') return load.place.status;
    return load.state === 'open' ? 'free' : load.state;
  },

  clock(time) {
    return new Date(time).toLocaleTimeString(texts.numbers, { hour: 'numeric', minute: '2-digit' });
  },

  day(time) {
    return new Date(time).toLocaleDateString(texts.numbers, { day: 'numeric', month: 'long', year: 'numeric' });
  },

  moment(time) {
    return new Date(time).toLocaleString(texts.numbers, { day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit' });
  },
});
