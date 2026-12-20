{{--
    The page's toast region (placed once in the layout). Show a toast with
    $dispatch('toast', { message, type }) in Alpine or $this->dispatch('toast', message: …,
    type: 'success') in Livewire. A flashed session('toast') shows on the next page.
    type: success | info | warning | danger.
--}}
@php
    $flash = session('toast');
    $initial = $flash ? [is_array($flash) ? $flash : ['message' => $flash, 'type' => 'success']] : [];
@endphp
<div x-data="toasts(@js($initial))" x-on:toast.window="add($event.detail)"
    class="pointer-events-none fixed inset-x-0 bottom-0 z-(--z-toast) flex flex-col items-center gap-s-2 p-s-4 sm:items-end sm:pe-s-6 sm:pb-s-6"
    role="region" aria-label="{{ __('ui.notifications') }}">
    <div aria-live="polite" aria-atomic="false" class="flex w-full flex-col items-center gap-s-2 sm:items-end">
        <template x-for="toast in items" :key="toast.id">
            <div x-on:mouseenter="pause(toast.id)" x-on:mouseleave="schedule(toast.id, 2500)"
                x-transition:enter="transition duration-(--dur-3) ease-out" x-transition:enter-start="opacity-0 translate-y-2"
                x-transition:leave="transition duration-(--dur-2)" x-transition:leave-end="opacity-0"
                class="pointer-events-auto flex w-full max-w-sm items-start gap-s-3 rounded-md bg-navy-900 p-s-4 text-sand-50 shadow-3" role="status">
                <span class="mt-0.5 shrink-0" :class="['success', 'info'].includes(toast.type) ? 'text-teal-300' : 'text-amber-400'">
                    <svg x-show="toast.type === 'success'" width="20" height="20" aria-hidden="true"><use href="#i-circle-check"/></svg>
                    <svg x-show="toast.type === 'info'" width="20" height="20" aria-hidden="true"><use href="#i-info"/></svg>
                    <svg x-show="toast.type === 'warning' || toast.type === 'danger'" width="20" height="20" aria-hidden="true"><use href="#i-triangle-alert"/></svg>
                </span>
                <p class="flex-1 text-sm" x-text="toast.message"></p>
                <button type="button" x-on:click="remove(toast.id)" class="-m-s-2 inline-flex size-11 shrink-0 items-center justify-center rounded-sm text-ink-inverse-muted hover:text-sand-50">
                    <x-icon name="x" :size="18" />
                    <span class="sr-only">{{ __('ui.dismiss') }}</span>
                </button>
            </div>
        </template>
    </div>
</div>
