// Home and content pages (resources/views/components): the hero film, the pinned product
// showcase and the grade rail. Like motion.js, nothing moves under reduced motion.

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const motionAllowed = () => document.documentElement.classList.contains('motion') && !reducedMotion.matches;

/**
 * The hero film loads only on a fast connection: never on Save-Data, 4G only, never with
 * reduced motion. Browsers without the Network Information API (Safari, Firefox) get it on
 * wide screens only. Until it plays, and off screen, the photo shows.
 */
export function heroFilm() {
    return {
        init() {
            const video = this.$el;
            const connection = navigator.connection;
            const fast = connection
                ? !connection.saveData && connection.effectiveType === '4g'
                : window.matchMedia('(min-width: 64rem)').matches;

            if (!motionAllowed() || !fast || !video.dataset.src) {
                return;
            }

            const source = document.createElement('source');
            source.src = video.dataset.src;
            source.type = video.dataset.type || 'video/mp4';
            video.append(source);
            video.addEventListener('playing', () => { video.dataset.playing = ''; }, { once: true });
            video.load();

            this.observer = new IntersectionObserver(([entry]) => {
                if (entry.isIntersecting) {
                    video.play().catch(() => {});
                } else {
                    video.pause();
                }
            });
            this.observer.observe(video);
        },
        destroy() {
            this.observer?.disconnect();
        },
    };
}

/**
 * Product showcase: CSS pins the stage for one screen per category; the step crossing the
 * middle of the screen picks the panel. The nav links are anchors to those steps.
 */
export function showcase() {
    return {
        active: 0,
        init() {
            this.observer = new IntersectionObserver((entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting) {
                        this.active = Number(entry.target.dataset.showcaseStep);
                    }
                }
            }, { rootMargin: '-50% 0px -50% 0px' });
            this.$el.querySelectorAll('[data-showcase-step]').forEach((step) => this.observer.observe(step));
        },
        destroy() {
            this.observer?.disconnect();
        },
    };
}

/** Grade rail: previous and next move by about a screen of cards, in reading direction. */
export function rail() {
    return {
        atStart: true,
        atEnd: false,
        init() {
            this.onResize = () => this.update();
            window.addEventListener('resize', this.onResize, { passive: true });
            this.$nextTick(() => this.update());
        },
        destroy() {
            window.removeEventListener('resize', this.onResize);
        },
        update() {
            const track = this.$refs.track;
            // scrollLeft is negative in right-to-left: compare distances, not positions.
            const position = Math.abs(track.scrollLeft);
            this.atStart = position < 4;
            this.atEnd = position + track.clientWidth >= track.scrollWidth - 4;
        },
        move(step) {
            const track = this.$refs.track;
            const card = track.querySelector('li');
            const rtl = getComputedStyle(track).direction === 'rtl';
            const distance = card ? Math.max(card.offsetWidth, track.clientWidth - card.offsetWidth) : track.clientWidth * 0.8;
            track.scrollBy({ left: step * distance * (rtl ? -1 : 1), behavior: motionAllowed() ? 'smooth' : 'auto' });
        },
        // A rail of photos (x-photo-rail) opens them full screen.
        async open(i) {
            const { openLightbox } = await import('./lightbox');
            openLightbox(this.$root, i);
        },
    };
}
