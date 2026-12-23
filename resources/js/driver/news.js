// The driver's news, and the phone that rings for them: part of the driver app (../driver.js).
// The browser asks its question only after the driver said yes to ours.

import { read, write } from './store.js';

const LATER = 'sarh.driver.push-later';
const WEEK = 7 * 864e5;

const bytes = (key) => Uint8Array.from(atob(key.replaceAll('-', '+').replaceAll('_', '/').padEnd(Math.ceil(key.length / 4) * 4, '=')), (char) => char.charCodeAt(0));
const isSame = (buffer, key) => !!buffer && new Uint8Array(buffer).toString() === bytes(key).toString();

export default (api, { pushKey }) => ({
  news: [],
  unread: 0,
  push: null, // null | ask | later | on | blocked | none

  watchNews() {
    navigator.serviceWorker?.addEventListener('message', ({ data }) => {
      if (data?.go !== undefined) this.go(data.go);
      if (data?.news) this.load();
      if (data?.online) this.sendWaiting();
    });
  },

  async refreshNews() {
    const { data, unread } = await api('GET', '/me/news');
    this.news = data;
    this.unread = unread;
    navigator.setAppBadge?.(unread).catch(() => {});
  },

  /** What is new stays marked while the driver looks at it. */
  async readNews() {
    if (!this.unread) return;
    this.unread = 0;
    navigator.clearAppBadge?.().catch(() => {});
    await api('POST', '/me/news/read').catch(() => {});
  },

  /** To the screen a piece of news is about. */
  go(link) {
    if (!link) {
      this.show('home');
      return;
    }
    history.pushState(null, '', location.pathname + link);
    this.fromHash();
  },

  // ---- Ringing
  async offerPush() {
    if (!pushKey || !['submitted', 'approved'].includes(this.me?.status) || !('PushManager' in window) || !('Notification' in window)) return;
    if (Notification.permission === 'granted') await this.ring().catch(() => {});
    else if (Notification.permission === 'denied') this.push = 'blocked';
    else this.push = read(LATER) > Date.now() - WEEK ? 'later' : 'ask';
  },

  async allowPush() {
    const answer = await Notification.requestPermission();
    await this.offerPush();
    // Phones without Google's services have nothing that could wake them.
    if (answer === 'granted' && this.push !== 'on') this.push = 'none';
  },

  pushLater() {
    write(LATER, Date.now());
    this.push = 'later';
  },

  /** Sent each time the app starts: the phone rings for whoever is signed in on it. */
  async ring() {
    const { pushManager } = await navigator.serviceWorker.ready;
    let phone = await pushManager.getSubscription();
    if (phone && !isSame(phone.options.applicationServerKey, pushKey)) {
      await phone.unsubscribe();
      phone = null;
    }
    phone ??= await pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(pushKey) });
    const { endpoint, keys } = phone.toJSON();
    await api('POST', '/me/push', { endpoint, keys, encoding: PushManager.supportedContentEncodings?.[0] });
    this.push = 'on';
  },

  /** Before signing out: the next driver on this phone does not get this one's news. */
  async stopRinging() {
    const registration = await navigator.serviceWorker?.getRegistration('/driver');
    const phone = await registration?.pushManager?.getSubscription();
    if (!phone) return;
    await api('DELETE', '/me/push', { endpoint: phone.endpoint });
    await phone.unsubscribe();
    this.push = null;
  },
});
