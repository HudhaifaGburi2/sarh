// Livewire (with Alpine and its focus/intersect/collapse plugins) is bundled here
// instead of being injected, so it is hashed, cached and starts in a known order.
// The layout prints @livewireScriptConfig; Filament pages keep Livewire's own injection.
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import siteNav from './nav';
import { gallery, stickyBar, thumbBar } from './catalogue';
import { bootQuoteLinks, quoteForm, reopenQuoteSheet, sheetSnap, turnstile } from './quote';
import { phoneField } from './phone';
import bootAnalytics from './analytics';
import bootMotion from './motion';
import { heroFilm, rail, showcase } from './story';
import { firstMistake, herePlace } from './register';
import { dialog, lazyImage, tabs, toasts, tooltip } from './ui';

// Make brand images available to Vite::asset() in Blade. Vite 8 drops an unused glob,
// so the result is kept on a global (fonts already reach the manifest through the CSS).
globalThis.__sarhAssets = import.meta.glob('../images/logos/*.svg', { eager: true, query: '?url', import: 'default' });

Alpine.data('siteNav', siteNav);
Alpine.data('dialog', dialog);
Alpine.data('tabs', tabs);
Alpine.data('toasts', toasts);
Alpine.data('tooltip', tooltip);
Alpine.data('lazyImage', lazyImage);
Alpine.data('gallery', gallery);
Alpine.data('stickyBar', stickyBar);
Alpine.data('thumbBar', thumbBar);
Alpine.data('quoteForm', quoteForm);
Alpine.data('phoneField', phoneField);
Alpine.data('sheetSnap', sheetSnap);
Alpine.data('turnstile', turnstile);
Alpine.data('heroFilm', heroFilm);
Alpine.data('showcase', showcase);
Alpine.data('rail', rail);
Alpine.data('firstMistake', firstMistake);
Alpine.data('herePlace', herePlace);

// A company's account whose session ended, or that was closed to this person, answers a press with an
// error page. Instead of showing it, start again at the account's door: it asks to sign in, or says why.
Livewire.interceptRequest(({ onError }) => onError(({ response, preventDefault }) => {
    const [door] = location.pathname.match(/^\/(ar|en)\/account(?=\/|$)/) ?? [];

    if (!door || ![403, 404, 419].includes(response.status)) return;
    preventDefault();
    if (response.status === 419) location.reload();
    else location.assign(door);
}));

bootAnalytics();
bootQuoteLinks();
Livewire.start();
reopenQuoteSheet();
bootMotion();
