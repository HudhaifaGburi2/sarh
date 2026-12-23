// The loads a driver can take and the trip they are on: part of the driver app (../driver.js).
// Rules live on the server (App\Loads, App\Shipments); here are only screens and buttons.

import * as outbox from './outbox.js';
import { shrink } from './photo.js';
import { read, remove, write } from './store.js';

/** The trip is kept on the phone: the driver needs its address and numbers without internet. */
const TRIP = 'sarh.driver.trip';
const REFRESH = 60000;
const ASK_AGAIN = 3000;
const OPENS_SOON = 15000;
/** The driver goes on after this long; the sending goes on too. */
const PATIENCE = 8000;
/** While the app is open on a trip: not oftener than this. After a step always. */
const PLACE_AGAIN = 15 * 60000;
/** Our own no to a step. Any other answer, from a server or a network in trouble, says nothing about it. */
const REFUSED = [404, 409, 413, 415, 422];
const LINK = /^#load-(\d+)$/;

const newKey = () => crypto.randomUUID?.() ?? Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');

const saved = () => {
  try {
    return JSON.parse(read(TRIP)) ?? null;
  } catch {
    return null;
  }
};

export default (api, texts) => ({
  loads: null, // null until we have asked
  open: {}, // the load on the screen
  kept: null, // the trip as the server last told it
  waiting: [], // what we have not received yet (outbox.js), without the photos
  trip: null, // the two together: what the screen shows
  answered: 0, // how many of the things we sent the server has answered
  history: null, // trips behind them with their pay; null until we have asked
  thanks: false, // just delivered
  sure: '', // 'take' or 'leave' while we ask "are you sure?"
  wanted: '', // the load of a shared link, kept while the driver signs in
  pressed: {}, // by request: its Idempotency-Key until we have the answer

  watchWork() {
    this.wanted = LINK.test(location.hash) ? location.hash : '';
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') this.load(); });
    setInterval(() => {
      if (document.visibilityState !== 'visible' || this.busy) return;
      if (!this.online && (this.me || this.view === 'offline')) this.load();
      else if (['home', 'load', 'trip', 'pay', 'news', 'points'].includes(this.view)) this.refreshWork();
    }, REFRESH);
  },

  hasWork() {
    return this.me?.status === 'approved';
  },

  async refreshWork() {
    if (!this.hasWork()) return;
    this.sendWaiting();
    try {
      const [loads] = await Promise.all([api('GET', '/loads'), this.refreshTrip(), this.refreshNews()]);
      this.loads = loads.data;
      this.pressed = {}; // what we now show is true, so the next press is a new one
      if (this.view === 'load') this.open = (await api('GET', `/loads/${this.open.number}`)).data;
      if (this.view === 'pay') this.history = await api('GET', '/me/trips');
      if (this.view === 'news') this.readNews();
      if (this.view === 'points') await this.refreshLoyalty();
      this.watchOpening();
      this.sayWhere();
    } catch (error) {
      if (error.status === 401) this.forget();
      else if (error.status === 0) this.online = false;
      else if (this.loads === null) this.notice = texts.failed;
    }
  },

  /** The trip as it is now: what the server said before it had something we sent meanwhile is asked again. */
  async refreshTrip() {
    const { answered } = this;
    const { data } = await api('GET', '/me/trip');
    if (answered === this.answered) this.keepTrip(data);
    else await this.refreshTrip();
  },

  keepTrip(trip) {
    this.kept = trip;
    this.putTogether();
    if (trip) write(TRIP, JSON.stringify(trip));
    else remove(TRIP);
    this.watchTrip();
  },

  /** While the photo of بوجر is being read: the driver may have to take it again, and should hear it before driving off. */
  watchTrip() {
    clearTimeout(this.askingTrip);
    if (this.trip?.certificate?.state !== 'reading') return;
    this.askingTrip = setTimeout(() => (this.busy ? this.watchTrip() : this.refreshWork()), ASK_AGAIN);
  },

  /** A load that opens for this driver in a moment: the first one gets it, so we look oftener. */
  watchOpening() {
    clearTimeout(this.askingLoad);
    if (this.view !== 'load' || this.open.refusal?.reason !== 'not_yet') return;
    this.askingLoad = setTimeout(() => (this.busy || document.visibilityState !== 'visible' ? this.watchOpening() : this.refreshWork()), OPENS_SOON);
  },

  async recallTrip() {
    this.kept = saved();
    await this.recallWaiting();
  },

  async recallWaiting() {
    this.waiting = (await outbox.kept(this.me?.key)).map(({ file, ...item }) => item);
    this.putTogether();
  },

  putTogether() {
    this.trip = this.kept && this.waiting.filter(({ tracking }) => tracking === this.kept.tracking_no)
      .reduce((trip, item) => outbox.ahead(trip, item, texts.paper), { ...this.kept });
  },

  isUnsent(tracking) {
    return this.waiting.some((item) => item.tracking === tracking);
  },

  /** A step or a photo: kept on the phone first, then sent. Without internet the driver goes on, and it is sent later. */
  async act(kind, name, { tracking = this.trip.tracking_no, file } = {}) {
    if (this.busy) return;
    this.busy = true;
    this.errors = {};
    this.notice = '';
    // After what already waits, also when the phone has put its clock back.
    const item = { id: newKey(), owner: this.me.key, order: Math.max(Date.now(), ...this.waiting.map(({ order }) => order + 1)), at: new Date().toISOString(), tracking, kind, name };
    if (file) item.file = await shrink(file);
    await outbox.keep(item);
    if (tracking === this.kept?.tracking_no) this.sendPlace(tracking, item.id);
    await this.recallWaiting();
    await this.sendForAWhile();
    if (this.waiting.length) this.askForSync();
    window.scrollTo(0, 0);
    this.busy = false;
    this.readOut();
  },

  sendForAWhile() {
    return Promise.race([this.sendWaiting(), new Promise((resolve) => { setTimeout(resolve, PATIENCE); })]);
  },

  /** One after the other, and only one round at a time. */
  sendWaiting() {
    if (!this.hasWork()) return;
    this.sending ??= this.sendAll().finally(() => { this.sending = null; });
    return this.sending;
  },

  async sendAll() {
    let refused = null;
    // Read again each time: another step, or where the truck was, may have been added.
    for (let [item] = await outbox.kept(this.me?.key); item; [item] = await outbox.kept(this.me?.key)) {
      const { id } = item;
      try {
        const { data } = await this.sendOne(item);
        if (!data) break; // not our answer, or cut short: sent again later
        await outbox.forget(id);
        this.arrived(item, data);
      } catch (error) {
        if (!REFUSED.includes(error.status)) {
          if (error.status === 401) this.forget();
          if (error.status === 403 && error.message) {
            this.forget();
            this.errors = { phone: error.message };
          }
          break;
        }
        // Refused: it will never be right, and the driver hears why.
        await outbox.forget(id);
        refused ??= error;
      }
    }
    if (!refused || !this.me) return;
    await this.recallWaiting();
    this.errors = refused.errors;
    this.notice = refused.errors.file ? '' : refused.message || texts.failed;
    this.load();
  },

  sendOne({ id, kind, name, tracking, at, file, place = {} }) {
    const headers = { 'Idempotency-Key': id };
    if (kind === 'step') return api('POST', `/me/trips/${tracking}/steps`, { step: name, at, ...place }, headers);
    const body = new FormData();
    body.append('file', file, 'photo.jpg');
    body.append('at', at);
    return api('POST', `/me/trips/${tracking}/papers/${name}`, body, headers);
  },

  arrived(item, trip) {
    this.answered++;
    this.waiting = this.waiting.filter(({ id }) => id !== item.id);
    if (item.tracking !== this.kept?.tracking_no) {
      if (this.view === 'pay') api('GET', '/me/trips').then((history) => { this.history = history; }).catch(() => {});
      return;
    }
    if (trip.status.value !== 'delivered') {
      this.keepTrip(trip);
      return;
    }
    // The trip is over: on to the pay, where a missing or poor receipt can still be sent.
    this.keepTrip(null);
    if (this.view === 'trip') {
      this.openTab('pay', true);
      this.thanks = true;
    }
  },

  /** Android wakes the service worker when the internet is back; the others send when the app opens. */
  askForSync() {
    navigator.serviceWorker?.ready.then(({ sync }) => sync?.register(`outbox-${document.documentElement.lang}`)).catch(() => {});
  },

  /** The phone keeps what was not sent: it goes out when the same driver signs in again. */
  forgetWork() {
    this.waiting = [];
    this.keepTrip(null);
    this.news = [];
    this.unread = 0;
    this.push = null;
    this.loads = null;
    this.history = null;
    this.loyalty = null;
    this.open = {};
  },

  async openTab(tab, replace = false) {
    this.thanks = false;
    this.show(tab, replace);
    this.chosen = false;
    this.choosing = null;
    if (['pay', 'news', 'points'].includes(tab)) await this.refreshWork();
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
    this.watchOpening();
    if (!found && !this.open.product && this.me) this.leaveScreen();
  },

  leaveScreen() {
    const { notice } = this;
    this.show('home', true);
    this.notice = notice;
  },

  /** One press is one request, also when its answer is lost and the driver presses again. */
  async press(method, path, body = null) {
    const press = `${method} ${path} ${JSON.stringify(body)}`;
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
    return this.act('step', this.trip.next.value);
  },

  async deliveredWithoutReceipt() {
    await this.act('step', 'delivered');
    this.sure = '';
  },

  /**
   * Where the truck is. In nobody's way: no place, no permission or no network is no error.
   * With a step that still waits it is kept beside it; else it follows on its own.
   */
  sendPlace(tracking, id = null) {
    this.placeSent = Date.now();
    navigator.geolocation?.getCurrentPosition(
      async ({ coords, timestamp }) => {
        const place = { latitude: coords.latitude, longitude: coords.longitude, accuracy: coords.accuracy };
        const item = id && await this.stillWaiting(id);
        if (item?.kind === 'step') await outbox.keep({ ...item, place });
        else api('POST', `/me/trips/${tracking}/position`, { ...place, at: new Date(timestamp).toISOString() }).catch(() => {});
      },
      () => {},
      { enableHighAccuracy: true, timeout: 30000, maximumAge: 60000 },
    );
  },

  /**
   * What is still on the phone once nothing is on its way. A place must not overtake the step
   * that begins the trip: before it the server keeps no place.
   */
  async stillWaiting(id) {
    for (;;) {
      await this.sending?.catch(() => {});
      const item = (await outbox.kept(this.me?.key)).find((other) => other.id === id);
      if (!item || !this.sending) return item;
    }
  },

  /** Between two steps, only when the driver has allowed it before: this never asks. */
  async sayWhere() {
    if (!this.kept?.locate || Date.now() - (this.placeSent ?? 0) < PLACE_AGAIN) return;
    const permission = await navigator.permissions?.query({ name: 'geolocation' }).catch(() => null);
    if (permission?.state === 'granted' && this.kept) this.sendPlace(this.kept.tracking_no);
  },

  /** بوجر at the loading site, which is read afterwards, or the customer's receipt, which ends the trip. */
  async sendPaper(paper, input, tracking = this.trip.tracking_no) {
    const file = input.files[0];
    input.value = '';
    if (!file || this.busy) return;
    this.uploading = paper;
    await this.act('paper', paper, { tracking, file });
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
