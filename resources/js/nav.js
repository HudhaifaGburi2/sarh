// Site header: transparent over a hero, solid navy after 80px of scroll, products
// mega-menu (hover intent 120ms, click, Esc, arrow keys) and the mobile menu sheet.
const SOLID_AFTER = 80;
const HOVER_INTENT = 120;

export default ({ overlay = false } = {}) => ({
    overlay,
    scrolled: false,
    megaOpen: false,
    megaTrap: false,
    menuOpen: false,
    timer: null,

    init() {
        this.onScroll();
    },

    get solid() {
        return !this.overlay || this.scrolled || this.megaOpen || this.menuOpen;
    },

    onScroll() {
        this.scrolled = window.scrollY > SOLID_AFTER;
    },

    hoverMega(open) {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => {
            if (open) {
                this.megaOpen = true;
            } else if (!this.megaTrap) {
                this.megaOpen = false;
            }
        }, open ? HOVER_INTENT : HOVER_INTENT + 60);
    },

    toggleMega() {
        clearTimeout(this.timer);
        const opening = !(this.megaOpen && this.megaTrap);
        this.megaOpen = opening;
        this.megaTrap = opening;
        if (opening) {
            this.$nextTick(() => this.megaItems()[0]?.focus());
        }
    },

    closeMega(returnFocus = true) {
        clearTimeout(this.timer);
        const wasTrapped = this.megaTrap;
        this.megaOpen = false;
        this.megaTrap = false;
        if (returnFocus && wasTrapped) {
            this.$refs.megaButton?.focus();
        }
    },

    megaItems() {
        return Array.from(this.$refs.mega?.querySelectorAll('[data-mega-item]') ?? []);
    },

    // Arrow keys move between tiles; in RTL the visual "next" is to the left.
    moveFocus(event) {
        const items = this.megaItems();
        const index = items.indexOf(document.activeElement);
        if (index === -1) return;
        const rtl = document.documentElement.dir === 'rtl';
        const step = { ArrowDown: 1, ArrowUp: -1, ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[event.key];
        if (!step) return;
        event.preventDefault();
        items[(index + step + items.length) % items.length].focus();
    },

    openMenu() {
        this.closeMega(false);
        this.menuOpen = true;
    },

    closeMenu() {
        this.menuOpen = false;
        this.$nextTick(() => this.$refs.menuButton?.focus());
    },
});
