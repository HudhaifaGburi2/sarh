// Full-screen photos for x-gallery (PhotoSwipe 5). Loaded on first use, so it costs
// nothing on pages where no one opens a photo. The caption bar shows the photo's caption,
// the grade and its key specs, and "Request quotation for this", which carries the photo.
//
// PhotoSwipe lays photos out left to right. On Arabic pages it gets them in reverse, so
// the next photo sits to the left: its arrows, arrow keys and swipes then follow the
// reading direction without any remapping, and our own counter shows the reading order.
import PhotoSwipe from 'photoswipe';
import 'photoswipe/style.css';

function element(tag, className, text, lang) {
  const node = document.createElement(tag);
  node.className = className;
  if (text) node.textContent = text;
  if (lang && lang !== document.documentElement.lang) {
    node.lang = lang;
    node.dir = lang === 'ar' ? 'rtl' : 'ltr';
  }
  return node;
}

export function openLightbox(root, index, onChange) {
  const labels = JSON.parse(root.dataset.lightbox || '{}');
  const rtl = document.documentElement.dir === 'rtl';
  const slides = [...root.querySelectorAll('[data-slide]')].map((slide) => ({
    src: slide.dataset.src,
    width: Number(slide.dataset.width),
    height: Number(slide.dataset.height),
    alt: slide.dataset.alt,
    caption: slide.dataset.caption,
    captionLang: slide.dataset.captionLang,
    quote: slide.dataset.quote,
  }));
  // Reading position <-> PhotoSwipe position (the same mapping both ways).
  const flip = (i) => (rtl ? slides.length - 1 - i : i);

  const pswp = new PhotoSwipe({
    dataSource: rtl ? [...slides].reverse() : slides,
    index: flip(index),
    mainClass: 'pswp--sarh',
    bgOpacity: 1,
    counter: false,
    showHideAnimationType: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'none' : 'fade',
    closeTitle: labels.close,
    zoomTitle: labels.zoom,
    arrowPrevTitle: rtl ? labels.next : labels.previous,
    arrowNextTitle: rtl ? labels.previous : labels.next,
    errorMsg: labels.error,
  });

  pswp.on('uiRegister', () => {
    pswp.ui.registerElement({
      // Not named "counter": PhotoSwipe skips elements named after an option set to false.
      name: 'reading-counter',
      className: 'pswp__counter',
      order: 5,
      onInit: (counter) => {
        counter.dir = 'ltr';
        const render = () => { counter.textContent = `${flip(pswp.currIndex) + 1} / ${slides.length}`; };
        pswp.on('change', render);
        render();
      },
    });

    pswp.ui.registerElement({
      name: 'caption-bar',
      appendTo: 'root',
      onInit: (bar) => {
        bar.dir = rtl ? 'rtl' : 'ltr';
        const render = () => {
          const data = pswp.currSlide?.data ?? slides[index];
          const text = element('div', 'pswp__caption-copy');
          text.append(element('p', 'pswp__caption-title', labels.title));
          if (data.caption) text.append(element('p', 'pswp__caption-text', data.caption, data.captionLang));
          if (labels.summary) text.append(element('p', 'pswp__caption-summary', labels.summary));
          bar.replaceChildren(text);
          if (!data.quote) return;
          const quote = element('a', 'pswp__caption-quote', labels.quote);
          quote.href = data.quote;
          quote.dataset.track = 'quote_open';
          bar.append(quote);
        };
        pswp.on('change', render);
        render();
      },
    });
  });

  pswp.on('change', () => onChange?.(flip(pswp.currIndex)));
  // PhotoSwipe's role="dialog" has no name of its own.
  pswp.on('afterInit', () => pswp.element?.setAttribute('aria-label', labels.dialog ?? labels.title ?? ''));
  // "Request quotation" in the caption opens the quote sheet: the lightbox steps aside.
  const close = () => pswp.close();
  window.addEventListener('open-dialog', close);
  pswp.on('destroy', () => window.removeEventListener('open-dialog', close));
  pswp.init();

  return pswp;
}
