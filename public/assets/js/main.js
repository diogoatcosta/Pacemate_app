/* main.js — starts the app: navigation, and one place that routes every click to the right action. */
import { state, isOrganizer } from './state.js';
import { api } from './api.js';
import { $, $$, ICON, NAV_ICON, closeSheet, toast, busy } from './ui.js';
import { loadDiscover, renderDiscover, discoverActions, updateLocationSuggestions } from './views/discover.js';
import { loadRunning, renderRunning, runningActions } from './views/running.js';
import { loadClub, renderClub, clubActions } from './views/club.js';
import { loadProfile, profileActions, onPrefInput } from './views/profile.js';
import { detailActions, openDetail } from './sheets/detail.js';
import { filterActions } from './sheets/filters.js';
import { formActions, submitForm, bindPaceInputs } from './sheets/form.js';
import { peopleActions } from './sheets/people.js';
import { openHelp } from './sheets/help.js';

state.user = JSON.parse($('#boot-data').textContent).user;
$('#helpBtn').innerHTML = ICON.info;
$('#helpBtn').setAttribute('aria-label', 'Help and pace fit guide');

/* Runners: Discover · My Running · Profile.  Organizers: My Club · Discover · Profile. */
const TABS = isOrganizer()
  ? [['club', 'My Club'], ['discover', 'Discover'], ['profile', 'Profile']]
  : [['discover', 'Discover'], ['running', 'My Running'], ['profile', 'Profile']];
const HOME = TABS[0][0];

$('#nav').innerHTML = TABS.map(([id, label]) => `
  <button class="nav__btn" type="button" data-tab="${id}">${NAV_ICON[id]}<span>${label}</span></button>`).join('');

async function setTab(tab, { scroll = true } = {}) {
  if (!TABS.some(([id]) => id === tab)) tab = HOME;
  state.tab = tab;
  $$('.view').forEach((v) => v.classList.toggle('is-active', v.id === `view-${tab}`));
  $$('.nav__btn').forEach((b) => (b.dataset.tab === tab ? b.setAttribute('aria-current', 'page') : b.removeAttribute('aria-current')));
  history.replaceState(null, '', `#${tab}`);
  if (scroll) $('#views').scrollTop = 0;

  if (tab === 'discover') { state.discover.stale || !state.discover.items.length ? await loadDiscover({ keep: state.discover.items.length > 0 }) : renderDiscover(); }
  if (tab === 'running') await loadRunning();
  if (tab === 'club') await loadClub({ force: true });
  if (tab === 'profile') await loadProfile();
}

/* ---------- every data-action in the HTML maps to one function here ---------- */
const actions = {
  ...discoverActions, ...runningActions, ...clubActions, ...profileActions,
  ...detailActions, ...filterActions, ...formActions, ...peopleActions,
  'close-sheet': () => closeSheet(),
  help: () => openHelp(),
  logout: (el) => busy(el, async () => {
    try { await api.logout(); } finally { window.location.href = 'login.php'; }
  }),
};

document.addEventListener('click', async (e) => {
  if (!e.target.closest('.location-picker')) {
    const suggestions = $('#locationSuggestions');
    if (suggestions) {
      suggestions.hidden = true;
      $('#locationSearch')?.setAttribute('aria-expanded', 'false');
    }
  }
  const tab = e.target.closest('[data-tab]');
  if (tab) return setTab(tab.dataset.tab);
  if (e.target.closest('#backdrop')) return closeSheet();
  if (e.target.closest('#helpBtn')) return openHelp();
  const el = e.target.closest('[data-action]');
  const fn = el && actions[el.dataset.action];
  if (!fn) return undefined;
  try { await fn(el, e); } catch (err) { toast(err.message || 'Something went wrong.', 'error'); }
  return undefined;
});

// Cards behave like buttons: Enter or Space opens them.
document.addEventListener('keydown', (e) => {
  if (e.target.matches?.('#locationSearch')) {
    if (e.key === 'ArrowDown') {
      const first = $('#locationSuggestions [role="option"]');
      if (first) { e.preventDefault(); first.focus(); }
    } else if (e.key === 'Escape') {
      const suggestions = $('#locationSuggestions');
      if (suggestions) suggestions.hidden = true;
      e.target.setAttribute('aria-expanded', 'false');
    }
  } else if (e.target.matches?.('.location-option') && e.key === 'ArrowUp') {
    e.preventDefault(); $('#locationSearch')?.focus();
  }
  if ((e.key === 'Enter' || e.key === ' ') && e.target.matches?.('.card[data-action]')) {
    e.preventDefault();
    openDetail(Number(e.target.dataset.id));
  }
});

document.addEventListener('input', (e) => {
  if (e.target.matches?.('#locationSearch')) updateLocationSuggestions(e.target);
  if (e.target.matches?.('[data-pref]')) onPrefInput(e.target);
});
document.addEventListener('submit', (e) => {
  if (e.target.id === 'activityForm') { e.preventDefault(); submitForm(e.target).catch((err) => toast(err.message, 'error')); }
});
bindPaceInputs();

/* ---------- small events sent by other modules ---------- */
document.addEventListener('pm:tab', (e) => setTab(e.detail));
document.addEventListener('pm:reload-running', () => loadRunning({ force: true }));
document.addEventListener('pm:club-changed', async () => {
  state.discover.stale = true;
  await loadClub({ force: true });
});

/* ---------- start ---------- */
const wanted = location.hash.slice(1);
setTab(TABS.some(([id]) => id === wanted) ? wanted : HOME, { scroll: false });

/* Assignment 3: links from TrailSense open a run directly: index.php?run=12 */
const linkedRun = Number(new URLSearchParams(location.search).get('run'));
if (Number.isInteger(linkedRun) && linkedRun > 0) {
  history.replaceState(null, '', `${location.pathname}${location.hash}`);
  openDetail(linkedRun);
}
