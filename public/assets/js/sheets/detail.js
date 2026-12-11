/* Run details (US03) with register / cancel (US04). Opens as a bottom sheet. */
import { state, isOrganizer } from '../state.js';
import { api } from '../api.js';
import { esc, ICON, levelBars, spotsBar, ring, avatar, openSheet, setSheetHTML, closeSheet, toast, confetti, busy, errorBox } from '../ui.js';
import { longDate, timeLabel, relativeDay, levelLabel, levelIndex, kmLabel, plural, fillPct, fillTone } from '../format.js';
import { trailBlockHTML, loadConditions, trailActions } from './trail.js';

let current = null;

export function detailHTML(a) {
  const pct = fillPct(a.registered, a.capacity);
  const org = isOrganizer();
  let cta = '';
  if (a.isRegistered && !a.hasStarted && a.status === 'published') {
    cta = `<div class="banner banner--ok">${ICON.check}<span>You are registered. See you at the start line!</span></div>
           <button class="btn btn--block btn--danger" type="button" data-action="leave" data-id="${a.id}">Cancel my registration</button>`;
  } else if (a.canRegister) {
    cta = `<button class="btn btn--block btn--primary" type="button" data-action="join-detail" data-id="${a.id}">Join this run</button>`;
  } else if (a.status === 'cancelled') {
    cta = `<div class="banner banner--bad">${ICON.alert}<span>This run was cancelled by the organizer.${a.isRegistered ? ' Your registration is kept in your history.' : ''}</span></div>`;
  } else if (a.blockReason && !org) {
    cta = `<div class="banner banner--info">${ICON.info}<span>${esc(a.blockReason)}</span></div>`;
  }
  if (a.isOwner) {
    cta += `<button class="btn btn--block btn--soft" type="button" data-action="manage" data-id="${a.id}">Manage participants</button>`;
  }

  const going = a.going ?? [];
  const more = Math.max(0, a.registered - going.length);

  return `
  <div class="detail-cover">
    <button class="icon-btn icon-btn--float" type="button" data-action="close-sheet" aria-label="Close" data-autofocus>${ICON.close}</button>
    <span class="detail-cover__club">${ICON.users}${esc(a.club.name)}</span>
  </div>
  <h2 class="sheet__title" id="sheetTitle">${esc(a.title)}</h2>
  <p class="when">${ICON.cal}<span><b>${esc(longDate(a.startsAt))}</b> at ${esc(timeLabel(a.startsAt))} <em>· ${esc(relativeDay(a.startsAt))}</em></span></p>

  <dl class="info-grid">
    <div class="info"><dt>${ICON.route}Distance</dt><dd>${esc(kmLabel(a.distanceKm))}</dd></div>
    <div class="info"><dt>${ICON.pace}Pace</dt><dd>${esc(a.paceLabel)}<small>min/km</small></dd></div>
    <div class="info"><dt>${ICON.level}Level</dt><dd>${levelBars(levelIndex(a.level))} ${esc(levelLabel(a.level))}</dd></div>
    ${a.match ? `<div class="info"><dt>${ICON.target}Pace fit</dt><dd class="fitline">${ring(a.match.score)}<span>${esc(a.match.label)}</span></dd></div>`
      : `<div class="info"><dt>${ICON.users}Spots</dt><dd>${a.spotsLeft} left</dd></div>`}
  </dl>

  <section class="block spots spots--${fillTone(pct)}">
    <h4>Places</h4>
    <p class="spots__big"><b>${a.registered}</b> of ${a.capacity} taken · ${a.spotsLeft === 0 ? '<b>run is full</b>' : `<b>${plural(a.spotsLeft, 'place')}</b> left`}</p>
    ${spotsBar(a.registered, a.capacity)}
  </section>

  <section class="block"><h4>Meeting point</h4>
    <p class="meeting">${ICON.pin}<span><strong>${esc(a.location)}</strong><br>${esc(a.city)}</span></p></section>
  ${a.trail ? trailBlockHTML(a) : ''}
  ${a.description ? `<section class="block"><h4>About this run</h4><p>${esc(a.description)}</p></section>` : ''}
  <section class="block"><h4>Who is going</h4>
    ${a.registered === 0 ? '<p class="muted">Nobody yet. Be the first to join.</p>'
      : `<ul class="going-list">${going.map((name, i) => `<li>${avatar(name, i)}<span>${esc(name)}</span></li>`).join('')}</ul>${more ? `<p class="muted going-more">And ${plural(more, 'other runner')}.</p>` : ''}`}
  </section>
  <div class="sheet__cta">${cta}</div>`;
}

export async function openDetail(id) {
  state.sheet = { type: 'detail', id };
  openSheet('<div class="skeleton skeleton--sheet" aria-hidden="true"></div><span class="sr-only" id="sheetTitle">Loading run</span>', () => { state.sheet = null; current = null; });
  try {
    const { activity } = await api.activity(id);
    if (state.sheet?.id !== id) return;
    current = activity;
    setSheetHTML(detailHTML(activity));
    document.querySelector('#sheetBody [data-autofocus]')?.focus();
    if (activity.trail) loadConditions(activity);
  } catch (e) {
    setSheetHTML(`<div class="sheet__head"><span></span><button class="icon-btn" type="button" data-action="close-sheet" aria-label="Close">${ICON.close}</button></div>${errorBox(e.message, 'close-sheet')}`);
  }
}

/** After a change, refresh the sheet and the lists behind it. */
async function changed(activity, message, button) {
  current = activity;
  setSheetHTML(detailHTML(activity));
  if (activity.trail) loadConditions(activity);
  toast(message);
  state.running.data = null;
  const { loadDiscover } = await import('../views/discover.js');
  await loadDiscover({ keep: true });
  if (state.tab === 'running') document.dispatchEvent(new CustomEvent('pm:reload-running'));
}

export const detailActions = {
  ...trailActions,
  'join-detail': (el) => busy(el, async () => {
    const { activity } = await api.join(Number(el.dataset.id));
    confetti(el);
    await changed(activity, "You're in! Registration confirmed.");
  }),
  leave: (el) => {
    if (!el.dataset.armed) { // two taps: the first one asks "are you sure?"
      el.dataset.armed = '1'; el.textContent = 'Tap again to confirm';
      setTimeout(() => { if (el.isConnected) { delete el.dataset.armed; el.textContent = 'Cancel my registration'; } }, 3500);
      return undefined;
    }
    return busy(el, async () => {
      const { activity } = await api.leave(Number(el.dataset.id));
      await changed(activity, 'Registration cancelled. Your place is free again.');
    });
  },
  manage: async (el) => {
    const { openPeople } = await import('./people.js');
    closeSheet();
    setTimeout(() => openPeople(Number(el.dataset.id)), 420);
  },
};
