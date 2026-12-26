// The phone field (x-phone-input): a flag and dial code that open a list to search in, beside the number.
// The list comes from App\Support\DialCodes, once a page: every field reads the same one.

// Arabic-Indic and Persian digits to Latin, as App\Support\Digits does on the server.
const latin = (text) => text.replace(/[٠-٩۰-۹]/g, (digit) => String(digit.charCodeAt(0) & 15));

// As PersonName::plain() writes the names that are searched.
const LETTERS = { 'أ': 'ا', 'إ': 'ا', 'آ': 'ا', 'ى': 'ي', 'ئ': 'ي', 'ة': 'ه', 'ؤ': 'و', 'ی': 'ي', 'ک': 'ك', 'ە': 'ه', 'ہ': 'ه' };
const plain = (text) => latin(text.toLowerCase()).replace(/[\u064B-\u0652\u0640\p{Cf}]+/gu, '')
  .replace(/./gu, (letter) => LETTERS[letter] ?? letter).replace(/[^\p{L}\p{N}]+/gu, ' ').trim();

const lists = {};
const countries = () => (lists[document.documentElement.lang] ??= JSON.parse(document.querySelector('[data-dial-codes]').textContent)
  .map(([id, flag, name, code, main, words]) => ({ id, flag, name, code, main: main === 1, words: ` ${words}` })));

/** "+962 79…" or "00962 79…" to the country and the rest. A code can be the start of no other, so the first that fits is right. */
const read = (typed, current) => {
  const text = latin(typed).trim();
  if (!/^(\+|00)/.test(text)) return null;
  const digits = text.replace(/^00/, '').replace(/\D/g, '');
  const fits = countries().filter(({ code }) => digits.startsWith(code.slice(1)));
  const found = fits.find(({ id }) => id === current) ?? fits.find(({ main }) => main) ?? fits[0];
  return found ? { country: found.id, rest: digits.slice(found.code.length - 1) } : null;
};

/**
 * number and country: the Livewire properties. Without one for the country the field gives one number, "+964" and what
 * was typed; without Livewire it goes in a hidden input. start: the country at first. first: those at the top of the list.
 */
export function phoneField({ number, country, start, first, flags }) {
  return {
    own: start,
    search: '',
    active: 0,

    init() {
      window.visualViewport?.addEventListener('resize', () => this.$refs.list?.open && this.fit());
      if (country) return;
      // What the server filled in: "+964770…".
      const value = (number ? this.$wire[number] : this.$refs.value.value) ?? '';
      const parts = read(value, this.own);
      this.own = parts?.country ?? this.own;
      this.$refs.number.value = parts?.rest ?? value;
    },

    get country() {
      return country ? this.$wire[country] : this.own;
    },

    set country(id) {
      if (country) this.$wire[country] = id;
      else this.own = id;
    },

    get chosen() {
      return countries().find(({ id }) => id === this.country);
    },

    flag: (option) => (option ? `${flags}/${option.flag}.webp` : ''),

    /** The countries that fit the search: those used most, then all, or what was found, best first. */
    get found() {
      const wanted = plain(this.search);
      const digits = wanted.replace(/ /g, '');
      if (wanted === '') {
        const top = first.map((id) => countries().find((option) => option.id === id)).filter(Boolean);
        return [...top.map((option) => ({ ...option, group: 'first' })), ...countries().map((option) => ({ ...option, group: 'all' }))];
      }
      if (/^\d+$/.test(digits)) {
        const code = `+${digits.replace(/^00/, '')}`;
        return countries().filter((option) => option.code.startsWith(code))
          .sort((a, b) => (b.code === code) - (a.code === code) || b.main - a.main);
      }
      // A whole word before the start of one, before any part; also behind the Arabic "the": عراق finds العراق.
      const rank = ({ words }) => {
        const at = (text) => words.includes(` ${text}`) || words.includes(` ال${text}`);
        return at(`${wanted} `) || words.endsWith(` ${wanted}`) ? 0 : at(wanted) ? 1 : 2;
      };
      return countries().filter(({ words }) => words.includes(wanted)).sort((a, b) => rank(a) - rank(b));
    },

    open() {
      this.search = '';
      this.$refs.list.showModal();
      this.fit();
      this.$nextTick(() => {
        this.active = Math.max(0, this.found.findIndex(({ id }) => id === this.country));
        this.show();
        // On a phone the keyboard would hide half of the list: it comes when the search is touched.
        (matchMedia('(pointer: fine)').matches ? this.$refs.search : this.$refs.options).focus({ preventScroll: true });
      });
    },

    close() {
      this.$refs.list.close();
    },

    /** On a phone the list is as high as what the keyboard leaves free. */
    fit() {
      this.$refs.list.style.setProperty('--free', `${Math.round(window.visualViewport?.height ?? innerHeight)}px`);
    },

    move(by) {
      this.active = Math.min(this.found.length - 1, Math.max(0, this.active + by));
      this.show();
    },

    show() {
      this.$nextTick(() => this.$refs.options.querySelector('[data-active]')?.scrollIntoView({ block: 'nearest' }));
    },

    pick(option) {
      if (!option) return;
      this.country = option.id;
      this.sync();
      this.$dispatch('country-picked', option.id);
      this.close();
      this.$refs.number.focus();
    },

    /** Typed, pasted or filled in by the browser. A whole number chooses its country, once it is all there. */
    typed(event) {
      const whole = event.type === 'change' || !/^(insertText|delete)/.test(event.inputType ?? '');
      const parts = whole ? read(this.$refs.number.value, this.country) : null;
      if (parts) {
        this.country = parts.country;
        this.$refs.number.value = parts.rest;
        if (country) this.$wire[number] = parts.rest;
        this.$dispatch('country-picked', parts.country);
      }
      this.sync();
    },

    sync() {
      if (country) return;
      const typed = latin(this.$refs.number.value).trim();
      const value = typed === '' || /^(\+|00)/.test(typed) ? typed : `${this.chosen?.code ?? ''}${typed}`;
      if (number) this.$wire[number] = value;
      else this.$refs.value.value = value;
    },
  };
}
