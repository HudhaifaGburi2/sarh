// Livewire (with Alpine and its focus/intersect/collapse plugins) is bundled here
// instead of being injected, so it is hashed, cached and starts in a known order.
// The layout prints @livewireScriptConfig; Filament pages keep Livewire's own injection.
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import siteNav from './nav';

// Make brand images available to Vite::asset() in Blade. Vite 8 drops an unused glob,
// so the result is kept on a global (fonts already reach the manifest through the CSS).
globalThis.__sarhAssets = import.meta.glob('../images/**', { eager: true, query: '?url', import: 'default' });

Alpine.data('siteNav', siteNav);

Livewire.start();
