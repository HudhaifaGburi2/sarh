// Grade page behaviour: the gallery (x-gallery) and the sticky quote bar.
// The lightbox itself (PhotoSwipe) is a separate chunk, loaded the first time a photo opens.

const reducedMotion = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

export function gallery({ total }) {
  return {
    index: 0,
    total,

    init() {
      const slides = [...this.$refs.track.children];
      // The slide that fills most of the track is the current one, whichever way it was moved.
      this.observer = new IntersectionObserver((entries) => {
        for (const entry of entries) {
          if (entry.isIntersecting) this.index = slides.indexOf(entry.target);
        }
      }, { root: this.$refs.track, threshold: 0.6 });
      slides.forEach((slide) => this.observer.observe(slide));
    },

    destroy() {
      this.observer?.disconnect();
    },

    go(i) {
      const track = this.$refs.track;
      const target = track.children[Math.max(0, Math.min(this.total - 1, i))];
      if (!target) return;
      // Measured on screen, so it is the same in left-to-right and right-to-left pages.
      const delta = target.getBoundingClientRect().left - track.getBoundingClientRect().left;
      track.scrollBy({ left: delta, behavior: reducedMotion() ? 'auto' : 'smooth' });
      this.index = [...track.children].indexOf(target);
    },

    next() { this.go(this.index + 1); },
    prev() { this.go(this.index - 1); },

    // Arrow keys follow the reading direction: in Arabic, left is "next".
    onKey(event) {
      if (event.target.closest('input, textarea, select')) return;
      const rtl = getComputedStyle(this.$root).direction === 'rtl';
      const keys = {
        ArrowRight: rtl ? 'prev' : 'next',
        ArrowLeft: rtl ? 'next' : 'prev',
        Home: 'first',
        End: 'last',
      };
      const action = keys[event.key];
      if (!action) return;
      event.preventDefault();
      if (action === 'first') this.go(0);
      else if (action === 'last') this.go(this.total - 1);
      else this[action]();
    },

    async open(i) {
      const { openLightbox } = await import('./lightbox');
      openLightbox(this.$root, i, (current) => this.go(current));
    },
  };
}

/** The bar under the thumb (x-thumb-bar): away while the page shows the same buttons itself. */
export function thumbBar() {
  return {
    hidden: false,

    init() {
      const own = [...document.querySelectorAll('main [data-page-actions]')];
      const shown = new Set();
      this.observer = new IntersectionObserver((entries) => {
        for (const entry of entries) shown[entry.isIntersecting ? 'add' : 'delete'](entry.target);
        this.hidden = shown.size > 0;
      });
      own.forEach((actions) => this.observer.observe(actions));
    },

    destroy() {
      this.observer?.disconnect();
    },
  };
}

export function stickyBar() {
  return {
    hidden: false,
    last: 0,

    init() {
      this.last = window.scrollY;
    },

    onScroll() {
      const y = window.scrollY;
      if (Math.abs(y - this.last) < 8) return;
      this.hidden = y > this.last && y > 160;
      this.last = y;
    },
  };
}
