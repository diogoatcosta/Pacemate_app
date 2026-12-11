/* My Club: the organizer dashboard (US07, US08, US09, US11). */
import { state } from '../state.js';
import { api } from '../api.js';
import { $, esc, ICON, spotsBar, skeleton, errorBox } from '../ui.js';
import { dateBadge, timeLabel, kmLabel, plural, relativeDay, fillPct, fillTone, levelLabel } from '../format.js';
import { openForm } from '../sheets/form.js';
import { openPeople } from '../sheets/people.js';

export async function loadClub({ force = false } = {}) {
  const c = state.club;
  if (c.data && !force) return;
  c.loading = !c.data; c.error = null;
  if (c.loading) renderClub();
  try { c.data = await api.club(); } catch (e) { c.error = e.message; }
  c.loading = false;
  renderClub();
}

const groups = (acts) => ({
  upcoming: acts.filter((a) => a.status === 'published' && !a.hasStarted).sort((x, y) => x.startsAt.localeCompare(y.startsAt)),
  past: acts.filter((a) => a.status === 'published' && a.hasStarted).sort((x, y) => y.startsAt.localeCompare(x.startsAt)),
  cancelled: acts.filter((a) => a.status === 'cancelled').sort((x, y) => y.startsAt.localeCompare(x.startsAt)),
});

const kpi = (icon, value, label, help) => `<div class="kpi"><span class="kpi__ico">${icon}</span><strong>${value}</strong><span class="kpi__lbl">${label}</span><span class="kpi__help">${help}</span></div>`;

function item(a, list) {
  const b = dateBadge(a.startsAt);
  const pct = fillPct(a.registered, a.capacity);
  const t = a.attendance;
  const cancelled = a.status === 'cancelled';
  const past = list === 'past';
  const status = cancelled ? '<span class="badge badge--bad">Cancelled</span>'
    : `<span class="badge badge--${pct >= 100 ? 'bad' : pct >= 80 ? 'warn' : 'ok'}">${a.registered}/${a.capacity}</span>`;
  const todo = past && t.pending > 0 && a.registered > 0;
  return `
  <article class="club-item ${cancelled ? 'is-cancelled' : ''}">
    <div class="club-item__top">
      <span class="datebadge datebadge--sm ${past || cancelled ? 'datebadge--past' : ''}"><b>${b.day}</b>${b.month}</span>
      <div class="club-item__main"><h3>${esc(a.title)}</h3>
        <p class="muted">${esc(relativeDay(a.startsAt))} · ${esc(timeLabel(a.startsAt))} · ${esc(a.city)}</p>
        <p class="muted">${esc(kmLabel(a.distanceKm))} · ${esc(a.paceLabel)} min/km · ${esc(levelLabel(a.level))}</p></div>
      ${status}
    </div>
    ${cancelled ? '' : `
    <div class="spots spots--${fillTone(pct)}"><p class="spots__text">${ICON.users}<b>${plural(a.registered, 'runner')}</b> registered <span>· ${a.spotsLeft} places left</span></p>${spotsBar(a.registered, a.capacity)}</div>
    ${past ? `<p class="tally tally--inline"><span class="tally__item tally__item--ok"><b>${t.present}</b> present</span><span class="tally__item tally__item--bad"><b>${t.absent}</b> absent</span><span class="tally__item ${todo ? 'tally__item--warn' : ''}"><b>${t.pending}</b> to record</span></p>` : ''}
    <div class="club-item__actions">
      <button class="btn ${todo ? 'btn--primary' : 'btn--soft'}" type="button" data-action="people" data-id="${a.id}">${todo ? 'Record attendance' : 'Participants'}</button>
      ${past ? '' : `<button class="btn btn--ghost" type="button" data-action="edit-run" data-id="${a.id}">Edit run</button>`}
    </div>`}
  </article>`;
}

const EMPTY = {
  upcoming: ['No upcoming runs', 'Publish your first run and runners can join it straight away.'],
  past: ['No past runs yet', 'After a run starts, record who showed up here.'],
  cancelled: ['No cancelled runs', 'Runs you cancel are kept here for your records.'],
};

export function clubHTML(s) {
  const c = s.club;
  if (c.loading && !c.data) return `<h1 class="title">My Club</h1>${skeleton(3, 'skeleton--panel')}`;
  if (c.error && !c.data) return `<h1 class="title">My Club</h1>${errorBox(c.error, 'reload-club')}`;
  const { club, stats, activities } = c.data;
  const g = groups(activities);
  const list = c.list;
  const needsCheckin = g.past.some((a) => a.registered > 0 && a.attendance.pending > 0);
  const tabs = [['upcoming', 'Upcoming'], ['past', 'Past'], ['cancelled', 'Cancelled']];
  return `
  <p class="eyebrow">${esc(s.user.name)} · organizer</p>
  <h1 class="title">${esc(club.name)}</h1>
  <div class="kpis">
    ${kpi(ICON.cal, stats.upcomingRuns, 'Upcoming runs', 'published and not started')}
    ${kpi(ICON.users, stats.registrations, 'Registered', 'in upcoming runs')}
    ${kpi(ICON.target, `${stats.fillRate}%`, 'Places filled', 'registered ÷ capacity')}
    ${kpi(ICON.check, stats.attended, 'Attended', 'all runs, all time')}
  </div>
  <button class="btn btn--primary btn--block btn--lg" type="button" data-action="create-run">${ICON.plus} Create a run</button>
  <div class="seg seg--full seg--tabs" role="tablist" aria-label="Your runs">
    ${tabs.map(([k, label]) => `<button type="button" role="tab" class="seg__btn ${list === k ? 'is-on' : ''}" aria-selected="${list === k}" data-action="club-list" data-value="${k}">${label} (${g[k].length})${k === 'past' && needsCheckin ? '<i class="dot" title="Attendance to record"></i>' : ''}</button>`).join('')}
  </div>
  <div class="stack" role="tabpanel">
    ${g[list].length ? g[list].map((a) => item(a, list)).join('') : `<div class="empty">${ICON.flash}<h3>${EMPTY[list][0]}</h3><p class="muted">${EMPTY[list][1]}</p></div>`}
  </div>`;
}

export function renderClub() { $('#view-club').innerHTML = clubHTML(state); }

const find = (id) => state.club.data?.activities.find((a) => a.id === id);

export const clubActions = {
  'reload-club': () => loadClub({ force: true }),
  'club-list': (el) => { state.club.list = el.dataset.value; renderClub(); },
  'create-run': () => openForm(null),
  'edit-run': (el) => { const a = find(Number(el.dataset.id)); if (a) openForm(a); },
  people: (el) => openPeople(Number(el.dataset.id)),
};
