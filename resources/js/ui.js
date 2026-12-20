// Alpine components for the UI primitives in resources/views/components.
// Kept as Alpine.data() objects so templates stay short and the logic is testable.

const isRtl = () => document.documentElement.dir === 'rtl';

/**
 * <x-modal> and <x-drawer>: a native <dialog> opened as modal (focus trap, Esc,
 * inert page, top layer). Open with $dispatch('open-dialog', 'name'), close with
 * $dispatch('close-dialog', 'name') or any [data-close] button inside.
 */
export function dialog(name) {
    return {
        name,
        opener: null,

        init() {
            this.$el.addEventListener('close', () => {
                // Return focus to whatever opened the dialog.
                if (this.opener?.isConnected) {
                    this.opener.focus({ preventScroll: true });
                }
                this.$dispatch('dialog-closed', this.name);
            });
            // Clicking the backdrop (the dialog element itself, outside the panel) closes it.
            this.$el.addEventListener('click', (event) => {
                if (event.target === this.$el) {
                    this.close();
                }
            });
        },

        open(target) {
            if (target !== this.name || this.$el.open) {
                return;
            }
            this.opener = document.activeElement;
            this.$el.showModal();
            this.$dispatch('dialog-opened', this.name);
        },

        close(target = this.name) {
            if (target === this.name && this.$el.open) {
                this.$el.close();
            }
        },
    };
}

/** <x-tabs>: ARIA tabs with roving tabindex; arrow keys follow the reading direction. */
export function tabs(initial) {
    return {
        active: initial,

        tabsList() {
            return [...this.$el.querySelectorAll('[role="tab"]')];
        },

        select(key, focus = false) {
            this.active = key;
            if (focus) {
                this.$nextTick(() => this.$el.querySelector(`[role="tab"][data-key="${key}"]`)?.focus());
            }
        },

        onKeydown(event) {
            const list = this.tabsList();
            const index = list.findIndex((tab) => tab.dataset.key === this.active);
            const forward = isRtl() ? 'ArrowLeft' : 'ArrowRight';
            const back = isRtl() ? 'ArrowRight' : 'ArrowLeft';
            let next = null;

            if (event.key === forward) next = list[(index + 1) % list.length];
            if (event.key === back) next = list[(index - 1 + list.length) % list.length];
            if (event.key === 'Home') next = list[0];
            if (event.key === 'End') next = list[list.length - 1];

            if (next) {
                event.preventDefault();
                this.select(next.dataset.key, true);
            }
        },
    };
}

/**
 * <x-toast>: one live region per page. Show a toast from Alpine with
 * $dispatch('toast', { message, type }) or from Livewire with
 * $this->dispatch('toast', message: '...', type: 'success').
 */
export function toasts(initial = []) {
    return {
        items: [],
        nextId: 1,

        init() {
            initial.forEach((toast) => this.add(toast));
        },

        add(detail) {
            const toast = Array.isArray(detail) ? detail[0] : detail;
            if (!toast?.message) {
                return;
            }
            const id = this.nextId++;
            this.items.push({ id, message: toast.message, type: toast.type ?? 'info', timer: null });
            this.schedule(id, toast.duration ?? 5000);
        },

        schedule(id, delay = 5000) {
            const item = this.items.find((toast) => toast.id === id);
            if (item) {
                clearTimeout(item.timer);
                item.timer = setTimeout(() => this.remove(id), delay);
            }
        },

        pause(id) {
            clearTimeout(this.items.find((toast) => toast.id === id)?.timer);
        },

        remove(id) {
            this.items = this.items.filter((toast) => toast.id !== id);
        },
    };
}

/** <x-tooltip>: shows on hover after a short delay and on keyboard focus; Esc hides. */
export function tooltip() {
    return {
        shown: false,
        timer: null,

        show(delay = 150) {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => (this.shown = true), delay);
        },

        hide() {
            clearTimeout(this.timer);
            this.shown = false;
        },
    };
}

/** <x-image>: fade the image in over its blurred placeholder once it has loaded. */
export function lazyImage() {
    return {
        loaded: false,

        init() {
            const img = this.$refs.img;
            this.loaded = img.complete && img.naturalWidth > 0;
        },
    };
}
