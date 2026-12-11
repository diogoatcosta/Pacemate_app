/* Participants and attendance for one run (US09, US10). */
import { state } from '../state.js';
import { api } from '../api.js';
import { $, esc, ICON, avatar, openSheet, setSheetHTML, closeSheet, toast, busy, errorBox } from '../ui.js';
import { whenLabel, plural, shortDate } from '../format.js';

let ctx = null; // { id, activity, people, marks }

const counts = () => {
  const v = Object.values(ctx.marks);
  return { present: v.filter((x) => x === true).length, absent: v.filter((x) => x === false).length, todo: v.filter((x) => x === null).length };
};
const dirty = () => ctx.people.some((p) => ctx.marks[p.userId] !== p.attended);

export function peopleHTML() {
  const { activity: a, people, marks } = ctx;
  const c = counts();
  const rows = people.map((p, i) => {
    const m = marks[p.userId];
    return `
    <li class="person">
      ${avatar(p.name, i)}
      <div class="person__who"><span class="person__name">${esc(p.name)}</span><span class="person__meta">Joined ${esc(shortDate(p.registeredAt).replace(/^\w+ /, ''))}</span></div>
      <div class="seg seg--sm" role="group" aria-label="Attendance of ${esc(p.name)}">
        <button type="button" class="seg__btn ${m === true ? 'is-ok' : ''}" data-action="mark" data-user="${p.userId}" data-value="present" aria-pressed="${m === true}">Present</button>
        <button type="button" class="seg__btn ${m === false ? 'is-bad' : ''}" data-action="mark" data-user="${p.userId}" data-value="absent" aria-pressed="${m === false}">Absent</button>
      </div>
      <button class="icon-btn icon-btn--sm" type="button" data-action="remove-person" data-user="${p.userId}" aria-label="Remove ${esc(p.name)} from this run">${ICON.close}</button>
    </li>`;
  }).join('');

  return `
  <div class="sheet__head">
    <h2 class="sheet__heading" id="sheetTitle">Participants</h2>
    <button class="icon-btn" type="button" data-action="close-sheet" aria-label="Close" data-autofocus>${ICON.close}</button>
  </div>
  <p class="people__run"><strong>${esc(a.title)}</strong><br><span class="muted">${esc(whenLabel(a.startsAt))} · ${plural(a.registered, 'runner')} of ${a.capacity}</span></p>
  ${a.status === 'cancelled' ? `<div class="banner banner--bad">${ICON.alert}<span>This run was cancelled. Attendance cannot be recorded.</span></div>` : ''}
  <div class="tally" aria-live="polite">
    <span class="tally__item tally__item--ok"><b>${c.present}</b> present</span>
    <span class="tally__item tally__item--bad"><b>${c.absent}</b> absent</span>
    <span class="tally__item"><b>${c.todo}</b> to record</span>
  </div>
  ${people.length ? `
    ${a.status === 'cancelled' ? '' : '<button class="btn btn--soft btn--sm" type="button" data-action="mark-all">Mark everyone present</button>'}
    <ul class="people">${rows}</ul>`
    : `<div class="empty">${ICON.users}<h3>No registrations yet</h3><p class="muted">Runners who join will appear here.</p></div>`}
  <div class="sheet__cta">
    <button class="btn btn--block btn--primary" type="button" data-action="save-attendance" ${people.length && dirty() && a.status !== 'cancelled' ? '' : 'disabled'}>Save attendance</button>
  </div>`;
}

export async function openPeople(id) {
  state.sheet = { type: 'people', id };
  openSheet('<div class="skeleton skeleton--sheet" aria-hidden="true"></div><span class="sr-only" id="sheetTitle">Loading participants</span>', () => { state.sheet = null; ctx = null; });
  try {
    load(await api.participants(id));
    setSheetHTML(peopleHTML());
    $('#sheetBody [data-autofocus]')?.focus();
  } catch (e) {
    setSheetHTML(`<div class="sheet__head"><span></span><button class="icon-btn" type="button" data-action="close-sheet" aria-label="Close">${ICON.close}</button></div>${errorBox(e.message, 'close-sheet')}`);
  }
}

function load(data) {
  ctx = { id: data.activity.id, activity: data.activity, people: data.participants, marks: Object.fromEntries(data.participants.map((p) => [p.userId, p.attended])) };
}
const repaint = () => setSheetHTML(peopleHTML());

export const peopleActions = {
  mark: (el) => {
    const target = el.dataset.value === 'present';
    const uid = el.dataset.user;
    ctx.marks[uid] = ctx.marks[uid] === target ? null : target; // tap again to clear
    repaint();
  },
  'mark-all': () => { ctx.people.forEach((p) => { ctx.marks[p.userId] = true; }); repaint(); },
  'save-attendance': (el) => busy(el, async () => {
    const records = ctx.people.filter((p) => ctx.marks[p.userId] !== p.attended).map((p) => ({ userId: p.userId, attended: ctx.marks[p.userId] }));
    load(await api.saveAttendance(ctx.id, records));
    repaint();
    toast('Attendance saved.');
    document.dispatchEvent(new CustomEvent('pm:club-changed', { detail: { keepSheet: true } }));
  }),
  'remove-person': (el) => {
    if (!el.dataset.armed) {
      el.dataset.armed = '1'; el.classList.add('is-armed'); el.setAttribute('aria-label', 'Tap again to confirm removal');
      setTimeout(() => { if (el.isConnected) { delete el.dataset.armed; el.classList.remove('is-armed'); } }, 3000);
      return undefined;
    }
    return busy(el, async () => {
      load(await api.removeParticipant(ctx.id, el.dataset.user));
      repaint();
      toast('Participant removed. The place is free again.');
      document.dispatchEvent(new CustomEvent('pm:club-changed', { detail: { keepSheet: true } }));
    });
  },
};
