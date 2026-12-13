import { getLenis, prefersReducedMotion } from '@/lib/motion';

/** £5 for whole amounts, £12.50 otherwise. */
export function fundMoney(amount, currency = 'GBP') {
    const value = Number(amount || 0);
    const digits = Math.round(value * 100) % 100 === 0 ? 0 : 2;
    return new Intl.NumberFormat('en-GB', { style: 'currency', currency, minimumFractionDigits: digits, maximumFractionDigits: digits }).format(value);
}

/** Scroll to a section of the page. Works with or without Lenis smooth scrolling. */
export function jumpTo(id, { immediate = false } = {}) {
    const el = document.getElementById(id);
    if (!el) return;

    // Lenis and scrollIntoView both honour the section's scroll-margin-top, which clears the fixed bar.
    const lenis = getLenis();
    if (lenis) lenis.scrollTo(el, { duration: 1.4, immediate, force: true });
    else el.scrollIntoView({ behavior: immediate || prefersReducedMotion() ? 'auto' : 'smooth', block: 'start' });
}

/**
 * Wrap every character in a span so text can be typed or flashed in one
 * letter at a time. Words stay unbroken; screen readers get the plain text.
 */
export function splitChars(el) {
    const text = el.textContent;
    el.textContent = '';
    el.setAttribute('aria-label', text);

    const chars = [];
    text.split(/(\s+)/).forEach((word) => {
        if (!word) return;
        if (/^\s+$/.test(word)) {
            el.appendChild(document.createTextNode(' '));
            return;
        }
        const wrap = document.createElement('span');
        wrap.style.whiteSpace = 'nowrap';
        wrap.setAttribute('aria-hidden', 'true');
        [...word].forEach((c) => {
            const span = document.createElement('span');
            span.className = 'fos-ch';
            span.textContent = c;
            wrap.appendChild(span);
            chars.push(span);
        });
        el.appendChild(wrap);
    });
    return chars;
}
