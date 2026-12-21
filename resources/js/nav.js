// Site header: transparent over a hero, solid navy after 80px of scroll, and the mobile
// menu sheet. Products is a plain link to the catalogue (no mega-menu).
const SOLID_AFTER = 80;

export default ({ overlay = false } = {}) => ({
    overlay,
    scrolled: false,
    menuOpen: false,

    init() {
        this.onScroll();
    },

    get solid() {
        return !this.overlay || this.scrolled || this.menuOpen;
    },

    onScroll() {
        this.scrolled = window.scrollY > SOLID_AFTER;
    },

    openMenu() {
        this.menuOpen = true;
    },

    closeMenu() {
        this.menuOpen = false;
        this.$nextTick(() => this.$refs.menuButton?.focus());
    },
});
