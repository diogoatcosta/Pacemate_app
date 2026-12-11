/* Profile: account, and for runners the preferences behind "Pace fit". */
import { state, isOrganizer } from '../state.js';
import { api } from '../api.js';
import { $, esc, ICON, toast, busy, skeleton, errorBox } from '../ui.js';
import { fmtPace, levelLabel, LEVELS } from '../format.js';

let draft = null;   // what the sliders show
let saved = null;   // what is stored on the server

export async function loadProfile({ force = false } = {}) {
  if (isOrganizer()) return renderProfile();
  if (state.prefs && !force) return renderProfile();
  renderProfile(true);
  try {
    state.prefs = (await api.profile()).profile;
    draft = { ...state.prefs }; saved = { ...state.prefs };
  } catch (e) { $('#view-profile').innerHTML = `<h1 class="title">Profile</h1>${errorBox(e.message, 'reload-profile')}`; return undefined; }
  return renderProfile();
}

const changed = () => draft && saved && (draft.paceSec !== saved.paceSec || draft.level !== saved.level || draft.preferredKm !== saved.preferredKm);

function prefsHTML() {
  const p = draft;
  return `
  <section class="panel">
    <div class="panel__head"><h2 class="panel__title">Pace fit</h2>${saved?.isDefault ? '<span class="badge badge--warn">Not set yet</span>' : '<span class="badge badge--ok">Saved</span>'}</div>
    <p class="muted">Tell PaceMate how you run. Every run gets a 0–100 fit score: 50 points for pace, 30 for level, 20 for distance.</p>
    <div class="range">
      <div class="range__top"><label for="paceRange">Comfortable pace</label><output id="paceValue">${fmtPace(p.paceSec)} <small>min/km</small></output></div>
      <input type="range" id="paceRange" data-pref="paceSec" min="240" max="480" step="5" value="${p.paceSec}">
      <div class="range__scale"><span>Faster</span><span>Slower</span></div>
    </div>
    <div class="range">
      <div class="range__top"><label for="kmRange">Favourite distance</label><output id="kmValue">${p.preferredKm} <small>km</small></output></div>
      <input type="range" id="kmRange" data-pref="preferredKm" min="3" max="21" step="1" value="${p.preferredKm}">
      <div class="range__scale"><span>3 km</span><span>21 km</span></div>
    </div>
    <div class="range" role="group" aria-labelledby="lvlLbl">
      <div class="range__top"><span id="lvlLbl">Level</span></div>
      <div class="seg seg--full">${LEVELS.map((l) => `<button type="button" class="seg__btn ${p.level === l ? 'is-on' : ''}" data-action="pref-level" data-value="${l}" aria-pressed="${p.level === l}">${levelLabel(l)}</button>`).join('')}</div>
    </div>
    <button class="btn btn--primary btn--block" type="button" data-action="save-prefs" id="savePrefs" ${changed() || saved?.isDefault ? '' : 'disabled'}>Save preferences</button>
  </section>`;
}

export function profileHTML(s) {
  const u = s.user;
  const org = u.role === 'organizer';
  return `
  <div class="profile-head">
    <div class="avatar-lg" aria-hidden="true">${esc((org && u.club ? u.club.name : u.name)[0])}</div>
    <div><h1>${esc(u.name)}</h1><p class="muted">${org ? `Organizer · ${esc(u.club?.name ?? '')}` : 'Runner'}</p><p class="muted">${esc(u.email)}</p></div>
  </div>
  <div class="stack">
    ${org ? `<section class="panel"><div class="panel__head"><h2 class="panel__title">Your club</h2></div><p><strong>${esc(u.club?.name ?? '')}</strong></p><p class="muted">Runs, participants and attendance are in the My Club tab.</p></section>`
          : (draft ? prefsHTML() : '')}
    <section class="panel"><div class="panel__head"><h2 class="panel__title">Help</h2></div>
      <button class="btn btn--ghost btn--block" type="button" data-action="help">${ICON.info} How to read the numbers</button></section>
    <button class="btn btn--ghost btn--block" type="button" data-action="logout">${ICON.logout} Log out</button>
  </div>`;
}

export function renderProfile(loading = false) {
  $('#view-profile').innerHTML = loading ? `<h1 class="title">Profile</h1>${skeleton(2, 'skeleton--panel')}` : profileHTML(state);
}

/** Sliders update the numbers live, without redrawing (so dragging stays smooth). */
export function onPrefInput(input) {
  const k = input.dataset.pref;
  draft[k] = Number(input.value);
  $('#paceValue').innerHTML = `${fmtPace(draft.paceSec)} <small>min/km</small>`;
  $('#kmValue').innerHTML = `${draft.preferredKm} <small>km</small>`;
  $('#savePrefs').disabled = !changed() && !saved.isDefault;
}

export const profileActions = {
  'reload-profile': () => loadProfile({ force: true }),
  'pref-level': (el) => { draft.level = el.dataset.value; renderProfile(); },
  'save-prefs': (el) => busy(el, async () => {
    try {
      const { profile } = await api.saveProfile({ paceSec: draft.paceSec, level: draft.level, preferredKm: draft.preferredKm });
      state.prefs = profile; draft = { ...profile }; saved = { ...profile };
      state.discover.stale = true; // fit scores change
      renderProfile();
      toast('Preferences saved. Your fit scores are updated.');
    } catch (e) { toast(e.message, 'error'); }
  }),
};
