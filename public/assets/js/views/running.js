/* My Running: upcoming and past runs plus a simple participation summary (US05, US06). */
import { state } from '../state.js';
import { api } from '../api.js';
import { $, esc, ICON, ring, skeleton, errorBox } from '../ui.js';
import { dateBadge, timeLabel, kmLabel, monthShort, plural, relativeDay, shortDate } from '../format.js';
import { openDetail } from '../sheets/detail.js';

export async function loadRunning({ force = false } = {}) {
  const r = state.running;
  if (r.data && !force) return;
  r.loading = true; r.error = null;
  renderRunning();
  try { r.data = await api.running(); } catch (e) { r.error = e.message; }
  r.loading = false;
  renderRunning();
}

function overview(m) {
  return `
  <section class="run-overview" aria-label="Running summary">
    <div class="run-overview__lead">
      <div><p class="run-overview__period">This month</p><p class="run-overview__caption">Attended distance</p></div>
      <p class="run-overview__distance">${Number(m.kmThisMonth.toFixed(1))}<small>km</small></p>
    </div>
    <dl class="run-overview__stats">
      <div><dt>Joined</dt><dd>${m.joined} <small>runs</small></dd></div>
      <div><dt>Attended</dt><dd>${m.attended} <small>runs</small></dd></div>
      <div><dt>Attendance</dt><dd>${m.attendanceRate === null ? '–' : `${m.attendanceRate}%`}</dd></div>
    </dl>
  </section>`;
}

function chart(monthly) {
  const max = Math.max(...monthly.map((m) => m.km), 1);
  const last = monthly.length - 1;
  const total = monthly.reduce((n, m) => n + m.km, 0);
  return `
  <section class="panel">
    <div class="panel__head"><h2 class="panel__title">Kilometres per month</h2><span class="panel__value">${Number(total.toFixed(1))} km in ${monthly.length} months</span></div>
    <div class="chart" role="img" aria-label="Kilometres run per month: ${monthly.map((m) => `${monthShort(m.month)} ${m.km}`).join(', ')}">
      ${monthly.map((m, i) => `
        <div class="chart__col ${i === last ? 'is-current' : ''}">
          <div class="chart__bar">
            <span class="chart__val">${m.km ? Number(m.km.toFixed(1)) : '–'}</span>
            <i style="height:${m.km ? Math.max(8, Math.round((m.km / max) * 104)) : 3}px"></i>
          </div>
          <span class="chart__lbl">${esc(monthShort(m.month))}</span>
        </div>`).join('')}
    </div>
    <p class="note">Only runs where the organizer marked you present count. Distances are never typed in by hand.</p>
  </section>`;
}

const upcomingRow = (u) => {
  const b = dateBadge(u.startsAt);
  const cancelled = u.status === 'cancelled';
  return `
  <button class="row row--btn ${cancelled ? 'is-cancelled' : ''}" type="button" data-action="open" data-id="${u.id}">
    <span class="datebadge datebadge--sm"><b>${b.day}</b>${b.month}</span>
    <span class="row__main"><span class="row__title">${esc(u.title)}</span>
      <span class="row__meta">${esc(relativeDay(u.startsAt))} · ${esc(timeLabel(u.startsAt))} · ${esc(u.city)}</span>
      <span class="row__meta">${esc(kmLabel(u.distanceKm))} · ${esc(u.paceLabel)} /km</span></span>
    ${cancelled ? '<span class="badge badge--bad">Cancelled</span>' : `<span class="badge badge--ok">${ICON.check}Registered</span>`}
  </button>`;
};

const PAST = {
  attended: ['badge--ok', 'Attended'],
  missed: ['badge--bad', 'Missed'],
  pending: ['badge--muted', 'Awaiting check-in'],
};
const pastRow = (p) => {
  const [cls, text] = PAST[p.attendance];
  const b = dateBadge(p.startsAt);
  return `
  <div class="row">
    <span class="datebadge datebadge--sm datebadge--past"><b>${b.day}</b>${b.month}</span>
    <span class="row__main"><span class="row__title">${esc(p.title)}</span>
      <span class="row__meta">${esc(shortDate(p.startsAt))} · ${esc(p.city)} · ${esc(kmLabel(p.distanceKm))}</span>
      ${p.trail ? `<button class="link small" type="button" data-action="open" data-id="${p.id}">Trail run · ${esc(p.trail.name)}: tell hikers how it was</button>` : ''}</span>
    <span class="badge ${cls}">${text}</span>
  </div>`;
};

export function runningHTML(s) {
  const r = s.running;
  if (r.loading && !r.data) return `<h1 class="title">My Running</h1>${skeleton(3, 'skeleton--panel')}`;
  if (r.error && !r.data) return `<h1 class="title">My Running</h1>${errorBox(r.error, 'reload-running')}`;
  const { upcoming, past, summary: m } = r.data;
  return `
  <h1 class="title">My Running</h1>
  ${overview(m)}

  ${chart(m.monthly)}

  <section class="panel">
    <div class="panel__head"><h2 class="panel__title">Upcoming</h2>${upcoming.length ? `<span class="panel__value">${plural(upcoming.filter((u) => u.status === 'registered').length, 'run')}</span>` : ''}</div>
    ${upcoming.length ? `<div class="rows">${upcoming.map(upcomingRow).join('')}</div>`
      : `<div class="empty empty--flat">${ICON.search}<h3>No upcoming runs</h3><p class="muted">Find one that fits your pace.</p><button class="btn btn--primary" type="button" data-action="goto-discover">Discover runs</button></div>`}
  </section>

  <section class="panel">
    <div class="panel__head"><h2 class="panel__title">Past runs</h2>${past.length ? `<span class="panel__value">${past.length}</span>` : ''}</div>
    ${past.length ? `<div class="rows">${past.map(pastRow).join('')}</div>`
      : `<div class="empty empty--flat">${ICON.flash}<h3>Your history starts with your first run</h3><p class="muted">Past runs and attendance show up here.</p></div>`}
  </section>`;
}

export function renderRunning() { $('#view-running').innerHTML = runningHTML(state); }

export const runningActions = {
  open: (el) => openDetail(Number(el.dataset.id)),
  'reload-running': () => loadRunning({ force: true }),
  'goto-discover': () => document.dispatchEvent(new CustomEvent('pm:tab', { detail: 'discover' })),
};
