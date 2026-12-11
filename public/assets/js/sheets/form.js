/* Create / edit a run (US07, US08, US11). The server validates again and sends one message per field. */
import { state } from '../state.js';
import { api, ApiError } from '../api.js';
import { $, $$, esc, ICON, openSheet, closeSheet, toast, busy } from '../ui.js';
import { fmtPace, toInputs, fromInputs, LEVELS, levelLabel } from '../format.js';

const CITIES = ['Porto', 'Gaia', 'Matosinhos', 'Valongo'];
/** A new run starts in two days at 18:30 unless the organizer changes it. */
const defaultStart = () => { const d = new Date(Date.now() + 2 * 864e5); d.setHours(18, 30, 0, 0); return d.toISOString(); };

const field = (name, label, input, hint = '') => `
  <div class="field"><label for="f-${name}">${label}</label>${input}${hint ? `<p class="field__hint">${hint}</p>` : ''}<p class="field__error" data-error-for="${name}" role="alert"></p></div>`;

const paceRange = (minValue, maxValue) => {
  const position = (value) => `${((value - 120) / 780) * 100}%`;
  return `
  <fieldset class="field pace-range">
    <legend>Pace range</legend>
    <div class="pace-range__readout">
      <div><label for="f-paceMin">Fastest</label><output id="paceMinValue">${fmtPace(minValue)} <small>min/km</small></output></div>
      <div><label for="f-paceMax">Slowest</label><output id="paceMaxValue">${fmtPace(maxValue)} <small>min/km</small></output></div>
    </div>
    <div class="pace-dual" data-pace-dual style="--pace-min:${position(minValue)};--pace-max:${position(maxValue)}">
      <div class="pace-dual__track"><span></span></div>
      <input id="f-paceMin" name="paceMin" type="range" min="120" max="900" step="5" value="${minValue}" data-pace-range aria-label="Fastest pace" aria-describedby="paceScale">
      <input id="f-paceMax" name="paceMax" type="range" min="120" max="900" step="5" value="${maxValue}" data-pace-range aria-label="Slowest pace" aria-describedby="paceScale">
    </div>
    <div class="pace-scale" id="paceScale"><span>Faster</span><span>Slower</span></div>
    <p class="field__error" data-error-for="paceMin" role="alert"></p>
    <p class="field__error" data-error-for="paceMax" role="alert"></p>
  </fieldset>`;
};

/* Assignment 3: optional TrailSense trail. The browser sends only the id; PaceMate's server checks it with TrailSense. */
const REGION_CITY = { Valongo: 'Valongo', 'Vila Nova de Gaia': 'Gaia', Porto: 'Porto', Matosinhos: 'Matosinhos' };
export const trailChosenHTML = (t) => (t ? `
  <p class="trail-chip trail-chip--picked">${ICON.mountain}<span>${esc(t.name)}</span>
    <button class="link" type="button" data-action="clear-trail">Change</button></p>` : '');

const trailPicker = (t) => `
  <fieldset class="field trailpick">
    <legend>Trail <span class="muted small">optional · from TrailSense</span></legend>
    <input type="hidden" name="trailId" id="f-trailId" value="${t ? t.id : ''}">
    <div id="trailChosen">${trailChosenHTML(t)}</div>
    <div class="trailpick__search" id="trailSearchBox" ${t ? 'hidden' : ''}>
      <input id="f-trailSearch" type="search" placeholder="Search a trail, e.g. Valongo or Castelo" autocomplete="off" aria-label="Search TrailSense trails" aria-controls="trailResults">
      <div class="trailpick__results" id="trailResults" role="listbox" aria-label="TrailSense trails"></div>
    </div>
    <p class="field__hint">On a trail, runners see TrailSense's weather and risk check, and hikers on TrailSense see your run.</p>
    <p class="field__error" data-error-for="trailId" role="alert"></p>
  </fieldset>`;

export const trailResultsHTML = (res) => {
  if (!res.available) return `<p class="muted small" role="status">${esc(res.message)}</p>`;
  if (!res.items.length) return '<p class="muted small" role="status">No trails found. Try another name or region.</p>';
  return res.items.map((t) => `<button class="trailpick__opt" type="button" role="option" data-action="pick-trail" data-id="${t.id}" data-name="${esc(t.name)}" data-km="${t.distanceKm}" data-region="${esc(t.region)}">
      <b>${esc(t.name)}</b><span>${esc(t.region)} · ${esc(String(t.distanceKm))} km · ${esc(t.difficulty)} · ↑${t.ascentM} m</span></button>`).join('');
};

export function formHTML(a) {
  const edit = Boolean(a);
  const when = toInputs(a ? a.startsAt : defaultStart());
  const level = a?.level ?? 'intermediate';
  const paceMin = a?.paceMin ?? 345;
  const paceMax = a?.paceMax ?? 390;
  return `
  <div class="sheet__head">
    <h2 class="sheet__heading" id="sheetTitle">${edit ? 'Edit run' : 'New run'}</h2>
    <button class="icon-btn" type="button" data-action="close-sheet" aria-label="Close" data-autofocus>${ICON.close}</button>
  </div>
  <form class="form" id="activityForm" novalidate>
    ${field('title', 'Title', `<input id="f-title" name="title" value="${esc(a?.title ?? '')}" maxlength="150" placeholder="Sunset Community Run" autocomplete="off">`)}
    <div class="field-row">
      ${field('date', 'Date', `<input id="f-date" name="date" type="date" value="${when.date}">`)}
      ${field('time', 'Time', `<input id="f-time" name="time" type="time" value="${when.time}">`)}
    </div>
    <p class="field__error" data-error-for="scheduledAt" role="alert"></p>
    <div class="field-row">
      ${field('city', 'City', `<select id="f-city" name="city">${CITIES.map((c) => `<option ${a?.city === c ? 'selected' : ''}>${c}</option>`).join('')}</select>`)}
      ${field('location', 'Meeting point', `<input id="f-location" name="location" value="${esc(a?.location ?? '')}" maxlength="255" placeholder="Parque da Cidade, main gate">`)}
    </div>
    ${trailPicker(a?.trail ?? null)}
    <div class="field-row">
      ${field('distanceKm', 'Distance (km)', `<input id="f-distanceKm" name="distanceKm" type="number" min="0.5" max="100" step="0.5" inputmode="decimal" value="${a?.distanceKm ?? ''}" placeholder="8">`)}
      ${field('capacity', 'Places', `<input id="f-capacity" name="capacity" type="number" min="1" max="1000" step="1" inputmode="numeric" value="${a?.capacity ?? ''}" placeholder="20">`,
        edit && a.registered ? `${a.registered} already registered` : '')}
    </div>
    ${paceRange(paceMin, paceMax)}
    <fieldset class="field"><legend>Level</legend>
      <div class="seg seg--full">${LEVELS.map((l) => `<label class="seg__opt"><input type="radio" name="level" value="${l}" ${l === level ? 'checked' : ''}><span>${levelLabel(l)}</span></label>`).join('')}</div>
      <p class="field__error" data-error-for="level" role="alert"></p>
    </fieldset>
    ${field('description', 'Description (optional)', `<textarea id="f-description" name="description" maxlength="1000" rows="3" placeholder="What should runners know? Warm-up, water stops, where to meet…">${esc(a?.description ?? '')}</textarea>`)}
    <p class="form__error" id="formError" role="alert"></p>
    <div class="sheet__cta">
      <button class="btn btn--block btn--primary" type="submit">${edit ? 'Save changes' : 'Publish run'}</button>
      ${edit ? `<button class="btn btn--block btn--danger" type="button" data-action="cancel-run" data-id="${a.id}">Cancel this run</button>` : ''}
    </div>
  </form>`;
}

export function openForm(activity = null) {
  state.sheet = { type: 'form', id: activity?.id ?? null };
  openSheet(formHTML(activity), () => { state.sheet = null; });
}

function showErrors(errors, general = '') {
  $$('.field__error').forEach((p) => { p.textContent = ''; });
  $$('#activityForm [aria-invalid]').forEach((i) => i.removeAttribute('aria-invalid'));
  let first = null;
  Object.entries(errors).forEach(([name, msg]) => {
    const p = $(`[data-error-for="${name}"]`);
    if (p) p.textContent = msg;
    const input = $(`#activityForm [name="${name}"]`);
    if (input) { input.setAttribute('aria-invalid', 'true'); first ??= input; }
  });
  $('#formError').textContent = general;
  first?.focus();
}

export async function submitForm(form) {
  const fd = new FormData(form);
  const editingId = state.sheet?.id ?? null;
  const num = (v) => (String(v).trim() === '' ? '' : Number(v));
  const payload = {
    title: fd.get('title'),
    description: fd.get('description'),
    scheduledAt: fromInputs(fd.get('date'), fd.get('time')),
    city: fd.get('city'),
    location: fd.get('location'),
    distanceKm: num(fd.get('distanceKm')),
    paceMin: num(fd.get('paceMin')),
    paceMax: num(fd.get('paceMax')),
    level: fd.get('level'),
    capacity: num(fd.get('capacity')),
    trailId: fd.get('trailId') ? Number(fd.get('trailId')) : null,
  };
  const button = form.querySelector('[type="submit"]');
  await busy(button, async () => {
    try {
      if (editingId) await api.updateActivity(editingId, payload); else await api.createActivity(payload);
      closeSheet();
      toast(editingId ? 'Run updated.' : 'Run published. Runners can find it now.');
      document.dispatchEvent(new CustomEvent('pm:club-changed'));
    } catch (e) {
      if (!(e instanceof ApiError)) throw e;
      // date and time share one server field
      const errors = { ...e.fields };
      if (errors.scheduledAt && !Object.keys(errors).some((k) => k === 'date')) errors.date = '';
      showErrors(errors, Object.keys(e.fields).length ? 'Please fix the highlighted fields.' : e.message);
    }
  });
}

let trailTimer = null;
async function searchTrails(q) {
  const box = $('#trailResults');
  if (!box) return;
  box.innerHTML = '<p class="muted small" role="status">Searching TrailSense…</p>';
  try { box.innerHTML = trailResultsHTML(await api.searchTrails(q)); } catch (e) { box.innerHTML = `<p class="muted small" role="status">${esc(e.message)}</p>`; }
}

export const formActions = {
  'pick-trail': (el) => {
    $('#f-trailId').value = el.dataset.id;
    $('#trailChosen').innerHTML = trailChosenHTML({ name: el.dataset.name });
    $('#trailSearchBox').hidden = true;
    const km = $('#f-distanceKm');
    if (km && !km.value) km.value = el.dataset.km;
    const city = REGION_CITY[el.dataset.region];
    if (city) $('#f-city').value = city;
    const p = $('[data-error-for="trailId"]'); if (p) p.textContent = '';
  },
  'clear-trail': () => {
    $('#f-trailId').value = '';
    $('#trailChosen').innerHTML = '';
    $('#trailSearchBox').hidden = false;
    $('#f-trailSearch')?.focus();
    searchTrails('');
  },
  'cancel-run': (el) => {
    if (!el.dataset.armed) {
      el.dataset.armed = '1'; el.textContent = 'Tap again to cancel this run';
      setTimeout(() => { if (el.isConnected) { delete el.dataset.armed; el.textContent = 'Cancel this run'; } }, 3500);
      return undefined;
    }
    return busy(el, async () => {
      await api.cancelActivity(Number(el.dataset.id));
      closeSheet();
      toast('Run cancelled. Registered runners will see it in My Running.');
      document.dispatchEvent(new CustomEvent('pm:club-changed'));
    });
  },
};

export function bindPaceInputs(root = document) {
  // Assignment 3: TrailSense trail search (debounced), and the list opens with all trails on focus.
  root.addEventListener('input', (e) => {
    if (e.target.id !== 'f-trailSearch') return;
    clearTimeout(trailTimer);
    trailTimer = setTimeout(() => searchTrails(e.target.value.trim()), 300);
  });
  root.addEventListener('focusin', (e) => {
    if (e.target.id === 'f-trailSearch' && !$('#trailResults').innerHTML) searchTrails('');
  });
  // Fixing a field removes its error straight away.
  root.addEventListener('input', (e) => {
    const f = e.target.closest?.('#activityForm [name]');
    if (!f) return;
    f.removeAttribute('aria-invalid');
    const p = $(`[data-error-for="${f.name}"]`);
    if (p) p.textContent = '';
    if (f.name === 'date' || f.name === 'time') { const d = $('[data-error-for="scheduledAt"]'); if (d) d.textContent = ''; }
    if (f.matches('[data-pace-range]')) {
      const min = root.querySelector('#f-paceMin'), max = root.querySelector('#f-paceMax');
      if (f.name === 'paceMin' && Number(min.value) > Number(max.value)) max.value = min.value;
      if (f.name === 'paceMax' && Number(max.value) < Number(min.value)) min.value = max.value;
      const dual = root.querySelector('[data-pace-dual]');
      dual?.style.setProperty('--pace-min', `${((Number(min.value) - 120) / 780) * 100}%`);
      dual?.style.setProperty('--pace-max', `${((Number(max.value) - 120) / 780) * 100}%`);
      [min, max].forEach((input) => {
        const output = root.querySelector(`#${input.name}Value`);
        if (output) output.innerHTML = `${fmtPace(Number(input.value))} <small>min/km</small>`;
      });
    }
  });
}
