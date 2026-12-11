/* ui.js — small UI building blocks shared by every screen: escaping, icons, toasts, bottom sheets. */
import { fillPct, fillTone, initialOf } from './format.js';
import { esc } from './escape.js';
export { esc };

export const $ = (sel, root = document) => root.querySelector(sel);
export const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];


const svg = (d, cls = '') => `<svg class="ico ${cls}" viewBox="0 0 24 24" aria-hidden="true" focusable="false">${d}</svg>`;
export const ICON = {
  pin: svg('<path d="M12 21s-7-6.2-7-11a7 7 0 1114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>'),
  route: svg('<circle cx="6" cy="18" r="2.5"/><circle cx="18" cy="6" r="2.5"/><path d="M8.5 18H15a3 3 0 000-6H9a3 3 0 010-6h6.5"/>'),
  pace: svg('<circle cx="12" cy="13" r="8"/><path d="M12 13l3.5-3.5M9.5 2.5h5"/>'),
  level: svg('<path d="M5 20v-5M12 20V9M19 20V4"/>'),
  users: svg('<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.6a3.5 3.5 0 010 6.8M18 14.4c2.2.7 3.5 2.6 3.5 5.6"/>'),
  cal: svg('<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/>'),
  clock: svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
  check: svg('<path d="M20 6L9 17l-5-5"/>'),
  close: svg('<path d="M18 6L6 18M6 6l12 12"/>'),
  back: svg('<path d="M15 18l-6-6 6-6"/>'),
  plus: svg('<path d="M12 5v14M5 12h14"/>'),
  search: svg('<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>'),
  filter: svg('<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>'),
  flash: svg('<path d="M13 2L3 14h9l-1 8 10-12h-9z"/>'),
  user: svg('<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>'),
  target: svg('<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>'),
  star: svg('<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>'),
  alert: svg('<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/>'),
  info: svg('<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>'),
  mountain: svg('<path d="M3 20l6.5-11 4 6.5 2.5-4L21 20z"/><path d="M8 12.5l1.5 1.5 1.5-1.5"/>'),
  logout: svg('<path d="M9 4H5a2 2 0 00-2 2v12a2 2 0 002 2h4M16 8l4 4-4 4M20 12H9"/>'),
};

export const NAV_ICON = { discover: ICON.search, running: ICON.flash, club: ICON.users, profile: ICON.user };

/** Three little bars: 1 = beginner, 2 = intermediate, 3 = advanced. */
export const levelBars = (n) => `<span class="lvl" aria-hidden="true">${[1, 2, 3].map((i) => `<i class="${i <= n ? 'on' : ''}"></i>`).join('')}</span>`;

/** Progress bar for spots taken. The text next to it always says the same thing in words. */
export function spotsBar(registered, capacity) {
  const pct = fillPct(registered, capacity);
  return `<div class="bar bar--${fillTone(pct)}" role="progressbar" aria-valuemin="0" aria-valuemax="${capacity}" aria-valuenow="${registered}" aria-label="${registered} of ${capacity} places taken"><i style="width:${pct}%"></i></div>`;
}

const AVATAR_COLORS = 5;
export const avatar = (name, i = 0, cls = '') => `<span class="avatar avatar--${(initialOf(name).charCodeAt(0) + i) % AVATAR_COLORS} ${cls}" aria-hidden="true">${esc(initialOf(name))}</span>`;

/** Ring that shows a 0-100 score. */
export const ring = (pct, big = false) => `<div class="ring ${big ? 'ring--lg' : ''}" style="--pct:${pct}" aria-hidden="true"><span>${pct}</span></div>`;

/* ---------- toasts ---------- */
export function toast(message, kind = 'ok') {
  const box = $('#toasts');
  if (!box) return;
  const el = document.createElement('div');
  el.className = `toast toast--${kind}`;
  el.setAttribute('role', kind === 'error' ? 'alert' : 'status');
  el.innerHTML = `${kind === 'error' ? ICON.alert : ICON.check}<span>${esc(message)}</span>`;
  box.append(el);
  setTimeout(() => {
    el.classList.add('is-out');
    el.addEventListener('animationend', () => el.remove(), { once: true });
    setTimeout(() => el.remove(), 600);
  }, kind === 'error' ? 4200 : 2600);
}

/* ---------- bottom sheet: focus is trapped inside, Esc closes, the page behind is inert ---------- */
let lastFocus = null;
let onClose = null;

export function openSheet(html, closeHandler = null) {
  const sheet = $('#sheet'), backdrop = $('#backdrop');
  lastFocus = document.activeElement;
  onClose = closeHandler;
  $('#sheetBody').innerHTML = html;
  sheet.hidden = false; backdrop.hidden = false;
  sheet.setAttribute('aria-hidden', 'false');
  document.body.classList.add('no-scroll');
  ['.topbar', '.views', '.nav'].forEach((s) => { const el = $(s); if (el) el.inert = true; });
  requestAnimationFrame(() => requestAnimationFrame(() => {
    sheet.classList.add('is-open'); backdrop.classList.add('is-open');
    sheet.querySelector('[data-autofocus]')?.focus() || $('.sheet__body', sheet).focus();
  }));
}

/** Replace the content of the open sheet without closing it (keeps scroll position). */
export function setSheetHTML(html) {
  const body = $('#sheetBody');
  const top = body.scrollTop;
  body.innerHTML = html;
  body.scrollTop = top;
}

export function closeSheet() {
  const sheet = $('#sheet'), backdrop = $('#backdrop');
  if (sheet.hidden) return;
  sheet.classList.remove('is-open'); backdrop.classList.remove('is-open');
  sheet.setAttribute('aria-hidden', 'true');
  document.body.classList.remove('no-scroll');
  ['.topbar', '.views', '.nav'].forEach((s) => { const el = $(s); if (el) el.inert = false; });
  const done = onClose; onClose = null;
  setTimeout(() => { if (!sheet.classList.contains('is-open')) { sheet.hidden = true; backdrop.hidden = true; $('#sheetBody').innerHTML = ''; } }, 400);
  lastFocus?.focus?.();
  done?.();
}

export const isSheetOpen = () => !$('#sheet').hidden && $('#sheet').classList.contains('is-open');

document.addEventListener('keydown', (e) => {
  if (!isSheetOpen()) return;
  if (e.key === 'Escape') { e.preventDefault(); closeSheet(); return; }
  if (e.key !== 'Tab') return;
  const items = $$('button:not([disabled]), [href], input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])', $('#sheet')).filter((el) => !el.closest('[hidden]'));
  if (!items.length) return;
  const first = items[0], last = items[items.length - 1];
  if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
  else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
});

/* ---------- small celebratory burst when joining a run ---------- */
export function confetti(from) {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const app = $('#app'), r = from.getBoundingClientRect(), ar = app.getBoundingClientRect();
  ['#E95F40', '#F0A21A', '#18A874', '#5B7CFA', '#ffffff'].forEach((color) => {
    for (let i = 0; i < 4; i++) {
      const p = document.createElement('i');
      p.className = 'confetti';
      p.style.cssText = `left:${r.left - ar.left + r.width / 2}px;top:${r.top - ar.top}px;background:${color};--dx:${(Math.random() - .5) * 170}px;--dy:${-50 + Math.random() * 130}px;--r:${Math.random() * 540}deg`;
      app.append(p);
      setTimeout(() => p.remove(), 1000);
    }
  });
}

/** Run an async action while a button shows it is busy; always re-enables it. */
export async function busy(button, fn) {
  if (button?.disabled) return undefined;
  if (button) { button.disabled = true; button.setAttribute('aria-busy', 'true'); }
  try { return await fn(); } finally {
    if (button?.isConnected) { button.disabled = false; button.removeAttribute('aria-busy'); }
  }
}

export const skeleton = (n = 2, cls = '') => Array.from({ length: n }, () => `<div class="skeleton ${cls}" aria-hidden="true"></div>`).join('');

export const errorBox = (message, action = 'retry') => `<div class="empty" role="alert">${ICON.alert}<h3>Could not load this</h3><p class="muted">${esc(message)}</p><button class="btn btn--primary" type="button" data-action="${action}">Try again</button></div>`;
