// The staff admin (AdminPanelProvider). A number field drops Arabic digits without a word, and
// codes (plates, ID numbers: the fields written left to right) are kept in Latin digits:
// ٤٥٫٥ typed or pasted becomes 45.5 before the browser looks at it.
const LATIN = { '٫': '.', '٬': '' };
'٠١٢٣٤٥٦٧٨٩'.split('').forEach((digit, i) => { LATIN[digit] = String(i); });
'۰۱۲۳۴۵۶۷۸۹'.split('').forEach((digit, i) => { LATIN[digit] = String(i); });
const ARABIC = /[٠-٩۰-۹٫٬]/g;

document.addEventListener('beforeinput', (event) => {
    const field = event.target;
    const typed = event.data ?? event.dataTransfer?.getData('text') ?? '';

    if (!(field instanceof HTMLInputElement) || (field.type !== 'number' && field.dir !== 'ltr') || typed.search(ARABIC) < 0) {
        return;
    }

    event.preventDefault();
    document.execCommand('insertText', false, typed.replace(ARABIC, (sign) => LATIN[sign]));
}, true);
