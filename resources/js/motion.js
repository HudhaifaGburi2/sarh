// Motion system. Attribute API (spec: COMPONENT LIBRARY > Motion system):
//   data-reveal="fade-up|fade|clip|words|lines|scale"   reveal once when scrolled into view
//   data-reveal-delay="160"                             delay in ms
//   data-parallax="0.1"                                 translate by 10% of the scroll offset
//   data-count-to="120"                                 count up once when visible
//
// Reveals are CSS transitions driven by one IntersectionObserver: transform and
// opacity only, will-change set just before and removed after. The inline script in
// the layout adds html.motion only when motion is allowed, so without JavaScript or
// with prefers-reduced-motion every element is visible from the first paint.
// GSAP + ScrollTrigger load on demand for pinned sections (delivery step 6); see ADR 0002.

const root = document.documentElement;
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const finePointer = window.matchMedia('(pointer: fine)');

const motionAllowed = () => root.classList.contains('motion') && !reducedMotion.matches;

let revealObserver;
let parallaxObserver;
let countObserver;
const parallaxActive = new Set();
let parallaxFrame = 0;
let lenis = null;

// ---- Reveal ---------------------------------------------------------------

/** Wrap every word of the element's text nodes in a span; nested markup (x-ltr) is kept. */
function splitWords(element) {
    if (element.dataset.split) {
        return element.querySelectorAll('.reveal-word');
    }

    const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
    const textNodes = [];
    while (walker.nextNode()) {
        if (walker.currentNode.textContent.trim() !== '') {
            textNodes.push(walker.currentNode);
        }
    }

    for (const node of textNodes) {
        const fragment = document.createDocumentFragment();
        for (const part of node.textContent.split(/(\s+)/)) {
            if (part === '') {
                continue;
            }
            if (/^\s+$/.test(part)) {
                fragment.append(part);
                continue;
            }
            const word = document.createElement('span');
            word.className = 'reveal-word';
            word.textContent = part;
            fragment.append(word);
        }
        node.replaceWith(fragment);
    }

    element.dataset.split = 'true';

    return element.querySelectorAll('.reveal-word');
}

/** Number the words (or their lines) so CSS can stagger them by --i. */
function prepareText(element, mode) {
    const words = [...splitWords(element)];

    if (mode === 'words') {
        words.forEach((word, i) => word.style.setProperty('--i', i));

        return;
    }

    // Lines: words on the same rendered line share an index.
    let line = -1;
    let lastTop = null;
    for (const word of words) {
        const top = Math.round(word.offsetTop);
        if (lastTop === null || Math.abs(top - lastTop) > 4) {
            line += 1;
            lastTop = top;
        }
        word.style.setProperty('--i', line);
    }
}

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
    setTimeout(cleanup, 2500);
}

function initReveals(scope) {
    const elements = scope.querySelectorAll('[data-reveal]:not(.is-revealed)');

    if (!motionAllowed()) {
        elements.forEach((element) => element.classList.add('is-revealed'));

        return;
    }

    revealObserver ??= new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (entry.isIntersecting) {
                revealObserver.unobserve(entry.target);
                reveal(entry.target);
            }
        }
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.12 });

    for (const element of elements) {
        const mode = element.dataset.reveal;
        if (mode === 'words' || mode === 'lines') {
            prepareText(element, mode);
        }
        if (element.dataset.revealDelay) {
            element.style.setProperty('--reveal-delay', `${parseInt(element.dataset.revealDelay, 10) || 0}ms`);
        }
        revealObserver.observe(element);
    }
}

// ---- Count up -------------------------------------------------------------

function formatNumber(value, decimals) {
    return new Intl.NumberFormat('en-US', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    }).format(value);
}

function countUp(element) {
    const target = parseFloat(element.dataset.countTo);
    const decimals = (element.dataset.countTo.split('.')[1] ?? '').length;
    const duration = 1400;
    const start = performance.now();
    const easeOut = (t) => 1 - Math.pow(1 - t, 4);

    const step = (now) => {
        const progress = Math.min((now - start) / duration, 1);
        element.textContent = formatNumber(target * easeOut(progress), decimals);
        if (progress < 1) {
            requestAnimationFrame(step);
        }
    };
    requestAnimationFrame(step);
}

function initCounters(scope) {
    const elements = scope.querySelectorAll('[data-count-to]:not([data-counted])');

    // The server renders the final figure; only animate when motion is allowed.
    if (!motionAllowed()) {
        return;
    }

    countObserver ??= new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (entry.isIntersecting) {
                countObserver.unobserve(entry.target);
                countUp(entry.target);
            }
        }
    }, { threshold: 0.5 });

    for (const element of elements) {
        element.dataset.counted = 'true';
        element.textContent = formatNumber(0, (element.dataset.countTo.split('.')[1] ?? '').length);
        countObserver.observe(element);
    }
}

// ---- Parallax -------------------------------------------------------------

function updateParallax() {
    parallaxFrame = 0;
    const viewportCenter = window.innerHeight / 2;

    for (const element of parallaxActive) {
        const rect = element.getBoundingClientRect();
        const factor = parseFloat(element.dataset.parallax) || 0.1;
        const limit = rect.height * 0.12; // --parallax-max
        const offset = (rect.top + rect.height / 2 - viewportCenter) * -factor;
        element.style.transform = `translate3d(0, ${Math.max(-limit, Math.min(limit, offset)).toFixed(1)}px, 0)`;
    }
}

function requestParallax() {
    if (!parallaxFrame && parallaxActive.size) {
        parallaxFrame = requestAnimationFrame(updateParallax);
    }
}

function initParallax(scope) {
    const elements = scope.querySelectorAll('[data-parallax]');

    if (!motionAllowed() || !elements.length) {
        return;
    }

    parallaxObserver ??= new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (entry.isIntersecting) {
                entry.target.style.willChange = 'transform';
                parallaxActive.add(entry.target);
            } else {
                entry.target.style.willChange = '';
                parallaxActive.delete(entry.target);
            }
        }
        requestParallax();
    });

    elements.forEach((element) => parallaxObserver.observe(element));
}

// ---- Smooth scroll (Lenis, desktop only, loaded on demand) ------------------

const scrollLocked = () => getComputedStyle(root).overflow === 'hidden' || document.querySelector('dialog[open]') !== null;

async function initSmoothScroll() {
    if (lenis || !motionAllowed() || !finePointer.matches) {
        return;
    }

    const { default: Lenis } = await import('lenis');
    lenis = new Lenis({
        autoRaf: true,
        autoToggle: true,
        anchors: { offset: -80 },
        // Never scroll the page behind an open menu, sheet or dialog.
        virtualScroll: () => !scrollLocked(),
        prevent: (node) => node.closest?.('[data-lenis-prevent], dialog') !== null,
    });
}

// ---- Page transitions (Livewire wire:navigate) -----------------------------

function curtain(state) {
    const element = document.getElementById('page-curtain');
    if (element && (state === 'out' || motionAllowed())) {
        element.dataset.state = state;
    }
}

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
    initCounters(scope);
    initParallax(scope);
}

export default function bootMotion() {
    window.__motionReady = true;
    motionOnBoot = root.classList.contains('motion');

    window.addEventListener('scroll', requestParallax, { passive: true });
    window.addEventListener('resize', requestParallax, { passive: true });

    reducedMotion.addEventListener('change', () => {
        if (reducedMotion.matches) {
            root.classList.remove('motion');
            document.querySelectorAll('[data-reveal]').forEach((element) => element.classList.add('is-revealed'));
            lenis?.destroy();
            lenis = null;
        }
    });

    document.addEventListener('livewire:navigate', () => curtain('in'));
    document.addEventListener('livewire:navigating', (event) => event.detail?.onSwap?.(restoreMotionFlag));
    document.addEventListener('livewire:navigated', () => {
        restoreMotionFlag();
        curtain('out');
        parallaxActive.clear();
        initMotion(document);
        lenis?.resize();
    });

    initMotion(document);

    const idle = window.requestIdleCallback ?? ((callback) => setTimeout(callback, 200));
    idle(() => initSmoothScroll());
}
