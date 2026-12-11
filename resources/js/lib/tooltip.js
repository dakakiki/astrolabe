/**
 * Tooltips for buttons: `v-tip="t('tips.clients.addConsultation')"` (registered in app.js and
 * portal/main.js). One bubble for the whole page, appended to <body> so no card or scroll box
 * clips it. It shows after a short pause under the mouse and at once on keyboard focus, hides on
 * leave, blur, click, Escape, scroll and resize, and is linked with aria-describedby while it
 * shows. Touch screens get none (no hover); the button's own words still say what it does.
 *
 * The same bubble also serves things that are not buttons and say their own words at once:
 * `showTooltip(el, text)` / `hideTooltip(el)` (the points of the chart wheel).
 *
 * A modal <dialog> and a full-screen element sit in the top layer, above <body>: there the
 * bubble moves inside the one that holds the element, or it would show behind it.
 */

const DELAY = 300;
const GAP = 8;
const MARGIN = 8;
const ID = 'app-tooltip';

/**
 * Where the bubble goes: centred above the element, below it when there is no room above, and
 * kept inside the viewport sideways. Pure, so it is tested without a browser.
 *
 * @param {{top: number, bottom: number, left: number, width: number}} anchor  element's box
 * @param {{width: number, height: number}} size  the bubble's size
 * @param {{width: number, height: number}} viewport
 */
export function placeTooltip(anchor, size, viewport) {
    let side = 'top';
    let top = anchor.top - GAP - size.height;
    if (top < MARGIN && anchor.bottom + GAP + size.height <= viewport.height - MARGIN) {
        side = 'bottom';
        top = anchor.bottom + GAP;
    }

    const centred = anchor.left + anchor.width / 2 - size.width / 2;
    const left = Math.max(MARGIN, Math.min(centred, viewport.width - MARGIN - size.width));

    return { top: Math.max(MARGIN, top), left, side };
}

let bubble = null;
let current = null;
// The element's own aria-describedby while the bubble is linked to it.
let describedBy = null;
let timer = null;

function element() {
    if (!bubble) {
        bubble = document.createElement('div');
        bubble.id = ID;
        bubble.className = 'tooltip';
        bubble.setAttribute('role', 'tooltip');
        bubble.hidden = true;
        document.body.appendChild(bubble);
    }

    return bubble;
}

// Where the bubble belongs for this element: the full-screen element or open modal dialog that
// holds it (both drawn above <body>), else <body>.
function host(el) {
    try {
        return el.closest(':fullscreen') ?? el.closest('dialog[open]') ?? document.body;
    } catch {
        return el.closest('dialog[open]') ?? document.body;
    }
}

function open(el, text) {
    clearTimeout(timer);
    if (!text || !el.isConnected) return;

    const tip = element();
    const parent = host(el);
    if (tip.parentElement !== parent) parent.appendChild(tip);
    tip.textContent = text;
    tip.hidden = false;
    tip.dataset.side = 'top';

    const place = placeTooltip(
        el.getBoundingClientRect(),
        { width: tip.offsetWidth, height: tip.offsetHeight },
        { width: document.documentElement.clientWidth, height: window.innerHeight },
    );
    tip.style.top = `${place.top}px`;
    tip.style.left = `${place.left}px`;
    tip.dataset.side = place.side;

    link(el);

    document.addEventListener('keydown', onKey, true);
    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
}

function show(el) {
    open(el, el._tip?.text);
}

function link(el) {
    if (current === el) return;
    unlink();
    current = el;
    describedBy = el.getAttribute('aria-describedby');
    el.setAttribute('aria-describedby', [describedBy, ID].filter(Boolean).join(' '));
}

function unlink() {
    if (!current) return;
    if (describedBy) current.setAttribute('aria-describedby', describedBy);
    else current.removeAttribute('aria-describedby');
    current = null;
    describedBy = null;
}

function hide() {
    clearTimeout(timer);
    if (bubble) bubble.hidden = true;
    unlink();
    document.removeEventListener('keydown', onKey, true);
    window.removeEventListener('scroll', hide, true);
    window.removeEventListener('resize', hide);
}

function onKey(event) {
    if (event.key === 'Escape') hide();
}

function textOf(value) {
    return typeof value === 'string' ? value.trim() : '';
}

/** Shows the bubble over an element at once, with the given words. */
export function showTooltip(el, text) {
    open(el, textOf(text));
}

/** Hides the bubble if it shows for this element. */
export function hideTooltip(el) {
    if (current === el) hide();
}

export const tip = {
    mounted(el, binding) {
        const state = { text: textOf(binding.value) };
        state.enter = (event) => {
            if (event.pointerType !== 'mouse') return;
            clearTimeout(timer);
            timer = setTimeout(() => show(el), DELAY);
        };
        state.leave = () => {
            if (current === el) hide();
            else clearTimeout(timer);
        };
        state.focus = () => {
            if (el.matches(':focus-visible')) show(el);
        };
        el._tip = state;
        el.addEventListener('pointerenter', state.enter);
        el.addEventListener('pointerleave', state.leave);
        el.addEventListener('pointerdown', state.leave);
        el.addEventListener('focus', state.focus);
        el.addEventListener('blur', state.leave);
    },

    updated(el, binding) {
        if (!el._tip) return;
        el._tip.text = textOf(binding.value);
        if (current === el) {
            if (el._tip.text) element().textContent = el._tip.text;
            else hide();
        }
    },

    beforeUnmount(el) {
        if (current === el) hide();
        const state = el._tip;
        if (!state) return;
        el.removeEventListener('pointerenter', state.enter);
        el.removeEventListener('pointerleave', state.leave);
        el.removeEventListener('pointerdown', state.leave);
        el.removeEventListener('focus', state.focus);
        el.removeEventListener('blur', state.leave);
        delete el._tip;
    },
};
