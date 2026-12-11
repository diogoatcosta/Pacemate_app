/* Discover screen: find a run (US01, US02) */
import { state, isOrganizer, activeFilterCount } from '../state.js';
import { api } from '../api.js';
import { $, esc, ICON, levelBars, spotsBar, ring, skeleton, errorBox, toast, confetti, busy } from '../ui.js';
import { dateBadge, timeLabel, shortDate, relativeDay, levelLabel, levelIndex, kmLabel, plural, fillPct, fillTone } from '../format.js';
import { openDetail } from '../sheets/detail.js';
import { openFilters, FILTER_LABELS } from '../sheets/filters.js';

let requestId = 0;

/** Load the list from the server with the current filters. Latest request wins. */
export async function loadDiscover({ keep = false } = {}) {
  const d = state.discover;
  const mine = ++requestId;
  d.loading = true; d.error = null;
  if (!keep) renderDiscover();
  try {
    const data = await api.discover(d.filters, d.sort === 'match' ? 'match' : '');
    if (mine !== requestId) return;
    Object.assign(d, { items: data.items, cities: data.cities, profile: data.profile, stale: false });
  } catch (e) {
    if (mine !== requestId) return;
    d.error = e.message;
  }
  d.loading = false;
  renderDiscover();
}

const ctaFor = (a) => {
  if (a.status === 'cancelled') return '<span class="badge badge--bad">Cancelled</span>';
  if (a.isRegistered) return `<button class="btn btn--ok" type="button" data-action="open" data-id="${a.id}">${ICON.check} Registered</button>`;
  if (a.canRegister) return `<button class="btn btn--primary" type="button" data-action="join" data-id="${a.id}">Join run</button>`;
  if (!isOrganizer() && a.spotsLeft === 0) return `<button class="btn btn--ghost" type="button" data-action="open" data-id="${a.id}">Full · details</button>`;
  return `<button class="btn btn--ghost" type="button" data-action="open" data-id="${a.id}">View run</button>`;
};

function spotsText(a) {
  if (a.spotsLeft === 0) return '<b>Full</b>';
  return `<b>${plural(a.spotsLeft, 'spot')}</b> left`;
}

const ART = [
  '<path d="M-24 54C36 54 44 20 104 20s72 43 128 43 75-36 139-36"/><circle cx="54" cy="44" r="6"/><circle cx="338" cy="27" r="6"/>',
  '<path d="M-24 20c55 0 66 40 122 40s63-36 119-36 74 35 154 35"/><circle cx="105" cy="60" r="6"/><circle cx="329" cy="58" r="6"/>',
  '<path d="M-24 47c42 0 52-28 97-28s61 35 111 35 71-35 120-35 72 22 91 22"/><circle cx="73" cy="19" r="6"/><circle cx="304" cy="19" r="6"/>',
];

const cardArt = (activity) => `<div class="card__art card__art--${activity.id % ART.length}" aria-hidden="true"><svg viewBox="0 0 400 72" preserveAspectRatio="none">${ART[activity.id % ART.length]}</svg></div>`;

export function locationMatches(cities, query) {
  const prefix = String(query ?? '').trim().toLocaleLowerCase();
  return prefix ? cities.filter((city) => city.toLocaleLowerCase().startsWith(prefix)) : [];
}

export function updateLocationSuggestions(input) {
  const list = $('#locationSuggestions');
  if (!list) return;
  const query = input.value.trim();
  if (!query) {
    list.hidden = true;
    input.setAttribute('aria-expanded', 'false');
    if (state.discover.filters.city) {
      state.discover.filters.city = '';
      loadDiscover({ keep: true });
    }
    return;
  }

  const matches = locationMatches(state.discover.cities, query);
  list.innerHTML = matches.length
    ? matches.map((city) => `<button class="location-option" type="button" role="option" aria-selected="false" data-action="set-city" data-value="${esc(city)}">${ICON.pin}<span>${esc(city)}</span></button>`).join('')
    : `<p class="location-empty" role="status">No locations starting with “${esc(query)}”.</p>`;
  list.hidden = false;
  input.setAttribute('aria-expanded', 'true');
}

function card(a) {
  const b = dateBadge(a.startsAt);
  const pct = fillPct(a.registered, a.capacity);
  const m = a.match;
  return `
  <article class="card" data-action="open" data-id="${a.id}" tabindex="0" role="button"
           aria-label="${esc(a.title)}, ${esc(shortDate(a.startsAt))} at ${esc(timeLabel(a.startsAt))}, ${esc(a.city)}">
    ${cardArt(a)}
    <div class="card__body">
      <div class="card__meta"><span class="chip-club">${esc(a.club.name)}</span><span class="datebadge datebadge--sm" aria-hidden="true"><b>${b.day}</b>${b.month}</span></div>
      <div class="card__head">
        <div class="card__titles">
          <p class="card__when">${esc(b.weekday)} · ${esc(timeLabel(a.startsAt))} <span>· ${esc(relativeDay(a.startsAt))}</span></p>
          <h3 class="card__title">${esc(a.title)}</h3>
        </div>
        ${m ? `<div class="fit" title="Pace fit: how well this run suits your pace, level and distance" aria-label="Pace fit ${m.score} percent, ${esc(m.label)}">${ring(m.score)}<span class="fit__lbl fit__lbl--${m.score >= 80 ? 'hi' : m.score >= 55 ? 'mid' : 'lo'}">${esc(m.label)}</span></div>` : ''}
      </div>
      <p class="card__place">${ICON.pin}<span>${esc(a.location)} · ${esc(a.city)}</span></p>
      ${a.trail ? `<p class="trail-chip">${ICON.mountain}<span>Trail run · ${esc(a.trail.name)}</span><span class="trail-chip__by">with TrailSense</span></p>` : ''}
      <dl class="metrics">
        <div class="metric"><dt>${ICON.route}Distance</dt><dd>${esc(kmLabel(a.distanceKm))}</dd></div>
        <div class="metric"><dt>${ICON.pace}Pace</dt><dd>${esc(a.paceLabel)}<small>min/km</small></dd></div>
        <div class="metric"><dt>${ICON.level}Level</dt><dd>${levelBars(levelIndex(a.level))}<span>${esc(levelLabel(a.level))}</span></dd></div>
      </dl>
      <div class="card__foot">
        <div class="spots spots--${fillTone(pct)}">
          <p class="spots__text">${ICON.users}${spotsText(a)} <span>· ${a.registered}/${a.capacity}</span></p>
          ${spotsBar(a.registered, a.capacity)}
        </div>
        ${ctaFor(a)}
      </div>
    </div>
  </article>`;
}

/** Best joinable run for this runner, shown big at the top when no filter is active. */
function topPick(items) {
  const pool = items.filter((a) => a.canRegister && a.match);
  return pool.length ? pool.reduce((best, a) => (a.match.score > best.match.score ? a : best)) : null;
}

function hero(a) {
  return `
  <section class="hero" aria-label="Top pick for you">
    <div class="hero__body">
      <span class="hero__tag">${ICON.star} Top pick for you · ${a.match.score}% fit</span>
      <h2>${esc(a.title)}</h2>
      <p>${esc(shortDate(a.startsAt))} · ${esc(timeLabel(a.startsAt))} · ${esc(kmLabel(a.distanceKm))} · ${esc(a.paceLabel)} min/km</p>
      <button class="btn btn--light" type="button" data-action="open" data-id="${a.id}">See details</button>
    </div>
  </section>`;
}

export function discoverHTML(s) {
  const d = s.discover, org = s.user?.role === 'organizer';
  const n = activeFilterCount();
  const detailFilters = ['distance', 'pace', 'level', 'date'].filter((k) => d.filters[k]);

  const locationSearch = `<div class="location-picker">
    <label class="sr-only" for="locationSearch">Search location</label>
    <div class="location-field">${ICON.pin}<input id="locationSearch" type="search" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="locationSuggestions" autocomplete="off" placeholder="Search location" value="${esc(d.filters.city)}"></div>
    <div class="location-suggestions" id="locationSuggestions" role="listbox" hidden></div>
  </div>`;

  let featured = '';
  let body;
  if (d.loading && !d.items.length) body = skeleton(2, 'skeleton--card');
  else if (d.error && !d.items.length) body = errorBox(d.error, 'reload-discover');
  else if (!d.items.length) {
    body = n
      ? `<div class="empty">${ICON.search}<h3>No runs match these filters</h3><p class="muted">Try another distance, pace or date, or see every city.</p><button class="btn btn--primary" type="button" data-action="clear-filters">Clear filters</button></div>`
      : `<div class="empty">${ICON.flash}<h3>No upcoming runs yet</h3><p class="muted">${org ? 'Create the first run from My Club.' : 'New runs are published by clubs all the time. Check back soon.'}</p></div>`;
  } else {
    const pick = !org && n === 0 ? topPick(d.items) : null;
    const rest = pick ? d.items.filter((a) => a.id !== pick.id) : d.items;
    featured = pick ? hero(pick) : '';
    body = `${pick && rest.length ? '<h2 class="section-title">More runs</h2>' : ''}<div class="list ${d.loading ? 'is-loading' : ''}">${rest.map(card).join('')}</div>`;
  }

  const fitHint = !org && d.profile?.isDefault && d.items.length
    ? `<p class="hint">${ICON.info}<span>Pace fit uses a default pace. <button class="link" type="button" data-action="goto-profile">Set your own</button> for better matches.</span></p>` : '';

  return `
    <h1 class="title">Discover runs</h1>
    ${locationSearch}
    <div class="toolbar">
      <p class="muted" id="resultCount" aria-live="polite">${d.loading ? 'Searching…' : esc(plural(d.items.length, 'run') + ' found')}</p>
      <div class="toolbar__right">
        ${org ? '' : `<div class="seg" role="group" aria-label="Sort runs">
          <button type="button" class="seg__btn ${d.sort === 'soon' ? 'is-on' : ''}" data-action="sort" data-value="soon" aria-pressed="${d.sort === 'soon'}">Soonest</button>
          <button type="button" class="seg__btn ${d.sort === 'match' ? 'is-on' : ''}" data-action="sort" data-value="match" aria-pressed="${d.sort === 'match'}">Best fit</button>
        </div>`}
        <button class="btn btn--ghost btn--sm" type="button" data-action="open-filters">${ICON.filter}Filters${detailFilters.length ? `<span class="count">${detailFilters.length}</span>` : ''}</button>
      </div>
    </div>
    ${detailFilters.length ? `<div class="chips active-filters" aria-label="Active filters">${detailFilters.map((k) =>
      `<button type="button" class="chip chip--active" data-action="clear-filter" data-key="${k}" aria-label="Remove filter ${esc(FILTER_LABELS[k][d.filters[k]])}">${esc(FILTER_LABELS[k][d.filters[k]])}${ICON.close}</button>`).join('')}</div>` : ''}
    ${fitHint}
    ${featured}
    ${body}`;
}

export function renderDiscover() {
  $('#view-discover').innerHTML = discoverHTML(state);
}

/* ---------- actions (called from main.js) ---------- */
export const discoverActions = {
  open: (el) => openDetail(Number(el.dataset.id)),
  'reload-discover': () => loadDiscover(),
  'set-city': (el) => { state.discover.filters.city = el.dataset.value; return loadDiscover({ keep: true }); },
  sort: (el) => { state.discover.sort = el.dataset.value; return loadDiscover({ keep: true }); },
  'clear-filter': (el) => { state.discover.filters[el.dataset.key] = ''; return loadDiscover({ keep: true }); },
  'clear-filters': () => { Object.keys(state.discover.filters).forEach((k) => { state.discover.filters[k] = ''; }); return loadDiscover({ keep: true }); },
  'open-filters': () => openFilters(),
  'goto-profile': () => document.dispatchEvent(new CustomEvent('pm:tab', { detail: 'profile' })),
  join: (el) => busy(el, async () => {
    const { activity } = await api.join(Number(el.dataset.id));
    confetti(el);
    toast(`You're in! ${activity.title} is in My Running.`);
    state.running.data = null;
    await loadDiscover({ keep: true });
  }),
};
