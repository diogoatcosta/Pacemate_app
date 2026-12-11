/* Filter panel: distance, pace, level, date (US02). Applied only when the runner taps "Show runs". */
import { state } from '../state.js';
import { $$, esc, openSheet, closeSheet, ICON } from '../ui.js';

export const FILTER_GROUPS = [
  ['distance', 'Distance', [['', 'Any'], ['short', 'Up to 5 km'], ['mid', '5–10 km'], ['long', 'Over 10 km']]],
  ['pace', 'Pace (min per km)', [['', 'Any'], ['fast', 'Fast · under 5:30'], ['steady', 'Steady · 5:30–6:30'], ['easy', 'Easy · over 6:30']]],
  ['level', 'Level', [['', 'Any'], ['beginner', 'Beginner'], ['intermediate', 'Intermediate'], ['advanced', 'Advanced']]],
  ['date', 'When', [['', 'Any'], ['today', 'Today'], ['week', 'Next 7 days'], ['weekend', 'This weekend']]],
];
/** key -> value -> text, used to label the active-filter chips */
export const FILTER_LABELS = Object.fromEntries(FILTER_GROUPS.map(([k, , opts]) => [k, Object.fromEntries(opts)]));

let draft = {};

function html() {
  return `
  <div class="sheet__head">
    <h2 class="sheet__heading" id="sheetTitle">Filters</h2>
    <button class="icon-btn" type="button" data-action="close-sheet" aria-label="Close filters" data-autofocus>${ICON.close}</button>
  </div>
  ${FILTER_GROUPS.map(([key, title, opts]) => `
    <section class="fgroup" aria-labelledby="fg-${key}">
      <h3 id="fg-${key}">${title}</h3>
      <div class="chips" role="group" aria-labelledby="fg-${key}">
        ${opts.map(([v, label]) => `<button type="button" class="chip ${draft[key] === v ? 'is-on' : ''}" data-action="pick-filter" data-key="${key}" data-value="${esc(v)}" aria-pressed="${draft[key] === v}">${esc(label)}</button>`).join('')}
      </div>
    </section>`).join('')}
  <div class="sheet__cta sheet__cta--row">
    <button class="btn btn--ghost" type="button" data-action="reset-draft">Clear all</button>
    <button class="btn btn--primary" type="button" data-action="apply-filters">Show runs</button>
  </div>`;
}

export function openFilters() {
  draft = { ...state.discover.filters };
  state.sheet = { type: 'filters' };
  openSheet(html(), () => { state.sheet = null; });
}

const repaint = () => $$('#sheetBody .chip').forEach((c) => {
  const on = draft[c.dataset.key] === c.dataset.value;
  c.classList.toggle('is-on', on); c.setAttribute('aria-pressed', String(on));
});

export const filterActions = {
  'pick-filter': (el) => { draft[el.dataset.key] = el.dataset.value; repaint(); },
  'reset-draft': () => { Object.keys(draft).forEach((k) => { if (k !== 'city') draft[k] = ''; }); repaint(); },
  'apply-filters': async () => {
    const { loadDiscover } = await import('../views/discover.js');
    Object.assign(state.discover.filters, { distance: draft.distance, pace: draft.pace, level: draft.level, date: draft.date });
    closeSheet();
    return loadDiscover({ keep: true });
  },
};
