// The quote sheet: "Request quotation" links open it, the form remembers the visitor's
// contact details, and a successful request opens WhatsApp with the message ready.
// Flow and reasons: docs/adr/0005-quote-requests-and-whatsapp.md.

import { track } from './analytics';

const STORAGE_KEY = 'sarh.quote.contact';
const REOPEN_KEY = 'sarh.quote.open';
const REMEMBERED = ['name', 'company', 'country', 'phoneCountry', 'phone'];
const QUOTE_PATH = /^\/(ar|en)\/quote\/?$/;

const toId = (value) => (/^\d+$/.test(value ?? '') ? Number(value) : null);

/**
 * Links to /{locale}/quote open the sheet instead of the page, with the grade and photo
 * from the link. Runs in the capture phase so wire:navigate never sees the click; the
 * /quote page itself has no sheet, so links there behave as plain links.
 */
export function bootQuoteLinks() {
  document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return;
    }
    const link = event.target.closest?.('a[href]');
    if (!link || link.target === '_blank' || link.hasAttribute('data-no-sheet') || !document.getElementById('quote-sheet')) {
      return;
    }
    const url = new URL(link.href, location.href);
    if (url.origin !== location.origin || !QUOTE_PATH.test(url.pathname)) {
      return;
    }

    event.preventDefault();
    event.stopPropagation();
    openQuoteSheet({ product: toId(url.searchParams.get('product')), photo: toId(url.searchParams.get('photo')) });
  }, true);

  // A product's card (x-product-card) is a form that goes to the same page with what was chosen on it.
  document.addEventListener('submit', (event) => {
    if (event.defaultPrevented || !event.target.matches?.('[data-quote-card]') || !document.getElementById('quote-sheet')) {
      return;
    }
    event.preventDefault();
    const chosen = new FormData(event.target);
    openQuoteSheet({ product: null, photo: null, category: toId(chosen.get('category')), choice: chosen.get('choice'), packing: chosen.get('packing') });
  });
}

const prefill = (wire, { product, photo, category = null, choice = null, packing = null }) => wire.prefill(product, photo, category, choice, packing);

export function openQuoteSheet(detail) {
  // Kept for a form that is still loading: it reads this when it starts.
  window.__quotePrefill = detail;
  window.dispatchEvent(new CustomEvent('quote-prefill', { detail }));
  window.dispatchEvent(new CustomEvent('open-dialog', { detail: 'quote' }));
}

/** The page had to load again because the site was updated while it was open (x-fresh-page): back to the form. */
export function reopenQuoteSheet() {
  let detail = null;
  try {
    detail = JSON.parse(sessionStorage.getItem(REOPEN_KEY) ?? 'null');
    sessionStorage.removeItem(REOPEN_KEY);
  } catch {
    // Storage is blocked: x-fresh-page did not load the page again either.
  }
  if (detail && document.getElementById('quote-sheet')) {
    openQuoteSheet({ product: null, photo: null, ...detail });
  }
}

/** Alpine data for the form's root element (resources/views/livewire/quote-form.blade.php). */
export function quoteForm({ sheet, whatsapp, account }) {
  // The component's element and $wire, kept from init(). Not $root or this.$wire in the
  // handlers: those are looked up from the element that ran the handler, and after a
  // submit Livewire has replaced it (the form becomes the success view).
  let root;
  let wire;

  return {
    sending: false,
    // Details are filled in: from the account of who is signed in, or from the last request in this browser.
    remembered: account,

    init() {
      root = this.$el;
      wire = this.$wire;
      if (sheet) {
        const pending = window.__quotePrefill;
        if (pending && (pending.category || pending.product !== wire.productId || pending.photo !== wire.mediaId)) {
          prefill(wire, pending);
        }
        window.addEventListener('quote-prefill', (event) => prefill(wire, event.detail));
      }
      this.recall();
      if (!wire.phoneCountry && !wire.country) {
        wire.locate(Intl.DateTimeFormat().resolvedOptions().timeZone ?? '');
      }
    },

    recall() {
      let saved;
      try {
        saved = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null');
      } catch {
        saved = null;
      }
      if (!saved || wire.name || wire.phone) {
        return;
      }
      REMEMBERED.forEach((key) => {
        if (typeof saved[key] === 'string') {
          wire[key] = saved[key];
        }
      });
      this.remembered = true;
    },

    forget() {
      localStorage.removeItem(STORAGE_KEY);
      REMEMBERED.forEach((key) => { wire[key] = ''; });
      this.remembered = false;
      this.$nextTick(() => root.querySelector('#f-phone')?.focus());
    },

    remember() {
      try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(Object.fromEntries(REMEMBERED.map((key) => [key, wire[key] ?? '']))));
      } catch {
        // Private mode or storage full: the form simply starts empty next time.
      }
    },

    /**
     * Submit. On a desktop the WhatsApp window is opened now, while the click still counts
     * as the visitor's action (no popup blocker), and pointed at wa.me once the request is
     * stored. Phones get the success screen's button instead: a blank tab there would show
     * the wa.me web page rather than the app.
     */
    async send() {
      if (this.sending) {
        return;
      }
      const popup = whatsapp && matchMedia('(pointer: fine)').matches ? window.open('', '_blank') : null;
      if (popup) {
        popup.opener = null;
        popup.document.title = root.dataset.popupTitle ?? '';
        popup.document.body.textContent = root.dataset.popupTitle ?? '';
      }

      this.sending = true;
      try {
        await wire.submit();
      } finally {
        this.sending = false;
      }

      if (!wire.reference) {
        popup?.close();
        this.$nextTick(() => {
          // A field cannot take the focus while "more details" is closed around it; a group of chips passes it to its first one.
          const wrong = root.querySelector('[aria-invalid="true"]');
          wrong?.closest('details')?.setAttribute('open', '');
          (wrong?.matches('fieldset') ? wrong.querySelector('input') : wrong)?.focus();
        });
        return;
      }

      this.remember();
      this.remembered = false;
      if (popup && wire.whatsappUrl) {
        popup.location.href = wire.whatsappUrl;
        track('whatsapp_open', { from: 'quote' });
        this.opened();
      } else {
        popup?.close();
      }
      this.$nextTick(() => root.querySelector('#quote-success-title')?.focus());
    },

    /** Tells the server the visitor reached WhatsApp (whatsapp_opened_at). */
    opened() {
      const url = wire.openedUrl;
      if (url) {
        navigator.sendBeacon?.(url) || fetch(url, { method: 'POST', keepalive: true }).catch(() => {});
      }
    },
  };
}

/**
 * Bottom-sheet behaviour below the drawer breakpoint: opens at 60% of the screen, snaps to
 * 95% when dragged up, when the form scrolls or when a field takes focus, and closes when
 * dragged down far enough.
 */
export function sheetSnap() {
  const SNAPS = [0.6, 0.95];
  const mobile = matchMedia('(width < 53.75rem)');
  // On a short screen 60% would show the title and the button, and hardly a field between them.
  const opening = () => SNAPS[innerHeight < 760 ? 1 : 0];

  return {
    dragging: null,

    init() {
      const dialog = this.$el.closest('dialog');
      this.dialog = dialog;
      dialog.addEventListener('dialog-opened', () => this.snap(mobile.matches ? opening() : null));
      dialog.addEventListener('close', () => this.snap(null));
      dialog.addEventListener('focusin', (event) => {
        if (mobile.matches && event.target.matches('input, select, textarea')) {
          this.snap(SNAPS[1]);
        }
      });
      this.$el.querySelector('[data-sheet-body]')?.addEventListener('scroll', (event) => {
        if (mobile.matches && event.target.scrollTop > 24) {
          this.snap(SNAPS[1]);
        }
      }, { passive: true });
      mobile.addEventListener('change', () => this.snap(dialog.open && mobile.matches ? opening() : null));
    },

    snap(fraction) {
      this.dialog.style.transition = '';
      this.dialog.style.height = fraction ? `${fraction * 100}dvh` : '';
    },

    start(event) {
      if (!mobile.matches || event.target.closest('button')) {
        return;
      }
      this.dragging = { y: event.clientY, height: this.dialog.getBoundingClientRect().height };
      this.dialog.style.transition = 'none';
      event.currentTarget.setPointerCapture(event.pointerId);
    },

    move(event) {
      if (!this.dragging) {
        return;
      }
      const height = Math.min(innerHeight * SNAPS[1], Math.max(innerHeight * 0.2, this.dragging.height - (event.clientY - this.dragging.y)));
      this.dialog.style.height = `${height}px`;
    },

    end() {
      if (!this.dragging) {
        return;
      }
      this.dragging = null;
      const fraction = this.dialog.getBoundingClientRect().height / innerHeight;
      if (fraction < 0.4) {
        this.snap(null);
        this.dialog.close();
        return;
      }
      this.snap(fraction < (SNAPS[0] + SNAPS[1]) / 2 ? SNAPS[0] : SNAPS[1]);
    },
  };
}

/** Cloudflare Turnstile widget, loaded only when its keys are configured. */
export function turnstile(siteKey) {
  return {
    widget: null,

    init() {
      const wire = this.$wire;
      const render = () => {
        this.widget = window.turnstile.render(this.$el, {
          sitekey: siteKey,
          language: document.documentElement.lang,
          callback: (token) => { wire.turnstileToken = token; },
          'expired-callback': () => { wire.turnstileToken = ''; },
        });
      };
      if (window.turnstile) {
        render();
      } else {
        const script = document.createElement('script');
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        script.async = true;
        script.onload = render;
        document.head.append(script);
      }
      window.addEventListener('turnstile-reset', () => window.turnstile?.reset(this.widget));
    },
  };
}
