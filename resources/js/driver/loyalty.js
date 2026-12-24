// Points, levels and rewards: part of the driver app (../driver.js). The rules live on the
// server (App\Loyalty); the screen is there once the office has opened the program.

import { read, remove, write } from './store.js';

/** The code of the driver who sent this one a link, kept until they sign in. */
const FROM = 'sarh.driver.from';

export default (api, texts) => ({
  loyalty: null, // null until we have asked
  choosing: null, // the reward while we ask "are you sure?"
  chosen: false, // just asked for one

  /** /driver?from=CODE: remembered, and taken out of the address before it is shared again. */
  watchInvite() {
    const address = new URL(location.href);
    const from = address.searchParams.get('from');
    if (!from) return;
    write(FROM, from.slice(0, 12));
    address.searchParams.delete('from');
    history.replaceState(null, '', address);
  },

  invitedBy() {
    const from = read(FROM);
    return from ? { from } : {};
  },

  forgetInvite() {
    remove(FROM);
  },

  async refreshLoyalty() {
    try {
      this.loyalty = (await api('GET', '/me/loyalty')).data;
    } catch (error) {
      if (error.status !== 404) throw error;
      // The office closed the program while this screen was open.
      this.loyalty = null;
      if (this.me) this.me.loyalty = null;
      this.notice = error.message;
      this.leaveScreen();
    }
  },

  async choose(reward) {
    const done = await this.run(async () => { this.loyalty = await this.press('POST', '/me/loyalty/requests', { reward: reward.id, points: reward.price }); });
    this.choosing = null;
    this.chosen = done;
    if (done) window.scrollTo(0, 0);
    this.load();
  },

  async callOff(request) {
    await this.run(async () => { this.loyalty = await this.press('DELETE', `/me/loyalty/requests/${request.id}`); });
    this.chosen = false;
    this.load();
  },

  inviteLink() {
    return `https://wa.me/?text=${encodeURIComponent(`${texts.invite} ${this.loyalty.invite.link}`)}`;
  },
});
