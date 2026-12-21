// Motion system. Attribute API (spec: COMPONENT LIBRARY > Motion system, ADR 0002):
//   data-reveal="fade-up|fade|draw"   reveal once, just before it scrolls into view
//   data-reveal-delay="60"            delay in ms, at most 180
//
// Calm by design: scrolling is the browser's own, text is never split or dimmed, and a
// block reveals with one short fade and a small rise, as a whole. The only staged moment is
// the hero's opening (data-intro, CSS only).
//
// Reveals are CSS transitions driven by one IntersectionObserver: transform and opacity
// only, will-change set just before and removed after. The inline script in the layout adds
// html.motion only when motion is allowed, so without JavaScript or with
// prefers-reduced-motion every element is visible from the first paint.

const root = document.documentElement;
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const MAX_DELAY = 180;

const motionAllowed = () => root.classList.contains('motion') && !reducedMotion.matches;

let revealObserver;

// ---- Reveal ---------------------------------------------------------------

function reveal(element) {
    element.style.willChange = 'transform, opacity';
    element.classList.add('is-revealed');

    const cleanup = (event) => {
        if (event && event.target !== element && !element.contains(event.target)) {
            return;
        }
        element.style.willChange = '';
        element.removeEventListener('transitionend', cleanup);
    };
    element.addEventListener('transitionend', cleanup);
    // transitionend never fires when durations are 0 or the element is display:none.
    setTimeout(cleanup, 1500);
}

function initReveals(scope) {
    const elements = scope.querySelectorAll('[data-reveal]:not(.is-revealed)');

    if (!motionAllowed()) {
        elements.forEach((element) => element.classList.add('is-revealed'));

        return;
    }

    // Starts as the block's top passes the bottom eighth of the screen, so it has settled by
    // the time it is read; nothing waits for the scroll to stop.
    revealObserver ??= new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (entry.isIntersecting) {
                revealObserver.unobserve(entry.target);
                reveal(entry.target);
            }
        }
    }, { rootMargin: '0px 0px -12% 0px', threshold: 0 });

    for (const element of elements) {
        const delay = Math.min(parseInt(element.dataset.revealDelay ?? '0', 10) || 0, MAX_DELAY);
        if (delay) {
            element.style.setProperty('--reveal-delay', `${delay}ms`);
        }
        revealObserver.observe(element);
    }
}

// ---- Page changes (Livewire wire:navigate) ---------------------------------

// wire:navigate copies <html> attributes from the new page, which drops html.motion.
// Put it back as the new body is swapped in, so reveal targets never flash visible.
let motionOnBoot = false;
const restoreMotionFlag = () => {
    if (motionOnBoot && !reducedMotion.matches) {
        root.classList.add('motion');
    }
};

// ---- Boot -----------------------------------------------------------------

export function initMotion(scope = document) {
    initReveals(scope);
}

export default function bootMotion() {
    window.__motionReady = true;
    motionOnBoot = root.classList.contains('motion');

    reducedMotion.addEventListener('change', () => {
        if (reducedMotion.matches) {
            root.classList.remove('motion');
            document.querySelectorAll('[data-reveal]').forEach((element) => element.classList.add('is-revealed'));
        }
    });

    document.addEventListener('livewire:navigating', (event) => event.detail?.onSwap?.(restoreMotionFlag));
    document.addEventListener('livewire:navigated', () => {
        restoreMotionFlag();
        initMotion(document);
    });

    initMotion(document);
}
