// Analytics events (cookieless Umami or Plausible, configured in config/sarh.php).
// Elements carry data-track="<event>" and optional data-track-<prop>="value" attributes;
// a click sends the event with those props. quote_submit comes from the quote form's
// "quote-sent" event. Every event is also dispatched on the document as "sarh:track", so
// tests and future tools can see it. Nothing here identifies the visitor.

export function track(name, props = {}) {
  try {
    if (typeof window.umami?.track === 'function') {
      window.umami.track(name, props);
    } else if (typeof window.plausible === 'function') {
      window.plausible(name, { props });
    }
  } catch {
    // Analytics must never break the page.
  }
  document.dispatchEvent(new CustomEvent('sarh:track', { detail: { name, props } }));
}

/** data-track-doc="msds" → { doc: 'msds' } */
function propsOf(element) {
  return Object.fromEntries(
    Object.entries(element.dataset)
      .filter(([key]) => key.startsWith('track') && key !== 'track')
      .map(([key, value]) => [key.charAt(5).toLowerCase() + key.slice(6), value]),
  );
}

export default function bootAnalytics() {
  // Capture phase: links that open the quote sheet stop the click before it bubbles.
  document.addEventListener('click', (event) => {
    const element = event.target.closest?.('[data-track]');
    if (element) {
      track(element.dataset.track, propsOf(element));
    }
  }, true);

  window.addEventListener('quote-sent', (event) => {
    const { grade, form, whatsapp } = event.detail ?? {};
    track('quote_submit', { grade: grade ?? 'none', form, whatsapp: whatsapp ? 'yes' : 'no' });
  });
}
