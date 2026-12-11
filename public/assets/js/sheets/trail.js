/* Assignment 3 — trail runs with TrailSense, inside the run details sheet:
   - before the run: TrailSense's risk verdict for the run window (weather, daylight, official warnings, trail reports);
   - after the run: participants tell TrailSense how the trail was, so hikers see it too.
   PaceMate's server talks to TrailSense; when TrailSense is down this block says so and the rest of the sheet works. */
import { api } from '../api.js';
import { $, esc, ICON, toast, busy } from '../ui.js';

const CONDITIONS = [['good', 'Good'], ['muddy', 'Muddy'], ['obstacle', 'Obstacle'], ['overgrown', 'Overgrown'], ['closed', 'Closed']];
const LEVEL_TEXT = { ok: 'Good to go', caution: 'Go prepared', warning: 'Think twice', unknown: 'Not enough data' };
const STATUS_TEXT = { ok: 'OK', caution: 'Caution', warning: 'Warning', unknown: 'Unknown', pending: 'Not published yet' };

/** Placeholder drawn with the sheet; loadConditions() fills it in. */
export function trailBlockHTML(a) {
  return `
  <section class="block trailbox" aria-labelledby="trailboxTitle">
    <h4 id="trailboxTitle">${ICON.mountain}Trail run · ${esc(a.trail.name)}</h4>
    <div id="trailConditions" aria-live="polite">${a.hasStarted ? '' : '<div class="skeleton skeleton--line" aria-hidden="true"></div><p class="muted small">Checking conditions with TrailSense…</p>'}</div>
    ${reportHTML(a)}
    ${a.trail.url ? `<p class="trailbox__link"><a class="link" href="${esc(a.trail.url)}" target="_blank" rel="noopener">Open this trail on TrailSense</a> <span class="muted small">(map, photos, reports)</span></p>` : ''}
  </section>`;
}

export function conditionsHTML(c) {
  if (c.state === 'not-needed' || c.state === 'no-trail') return '';
  if (c.state !== 'ok') {
    return `<div class="banner banner--info">${ICON.info}<span>${esc(c.message)}</span></div>`;
  }
  const lvl = ['ok', 'caution', 'warning'].includes(c.level) ? c.level : 'unknown';
  const factors = c.factors.filter((f) => !['ok', 'pending'].includes(f.status)).slice(0, 3);   // 'pending' = IPMA not published yet (advisory)
  return `
    <div class="verdict verdict--${lvl}">
      <p class="verdict__title"><b>${esc(c.verdict.title || LEVEL_TEXT[lvl])}</b> <span class="verdict__tag">${esc(STATUS_TEXT[lvl] ?? lvl)}</span></p>
      ${c.verdict.reason ? `<p class="verdict__reason">${esc(c.verdict.reason)}</p>` : ''}
      <p class="muted small">For ${esc(c.window.start)}–${esc(endTime(c.window.start, c.window.duration))} (about ${c.window.duration} min at the slowest pace)${c.sunset ? ` · sunset ${esc(c.sunset)}` : ''}</p>
    </div>
    ${factors.length ? `<ul class="factors">${factors.map((f) => `
      <li class="factor factor--${esc(f.status)}"><span class="factor__name">${esc(f.label)}: <b>${esc(STATUS_TEXT[f.status] ?? f.status)}</b>${f.observed ? ` · ${esc(f.observed)}` : ''}</span>
        ${f.precaution ? `<span class="factor__tip">${esc(f.precaution)}</span>` : ''}</li>`).join('')}</ul>`
      : '<p class="muted small">Nothing to watch out for in the forecast and the latest trail reports.</p>'}
    ${c.complete ? '' : '<p class="muted small">Some data is not available yet (the forecast covers about two weeks).</p>'}
    <p class="muted small">Risk check by TrailSense: Open-Meteo forecast, IPMA warnings and recent reports from hikers and runners.</p>`;
}

function endTime(start, minutes) {
  const [h, m] = start.split(':').map(Number);
  const t = h * 60 + m + minutes;
  return `${String(Math.floor(t / 60) % 24).padStart(2, '0')}:${String(t % 60).padStart(2, '0')}`;
}

export function reportHTML(a) {
  const r = a.trailReport;
  const label = (k) => CONDITIONS.find(([v]) => v === k)?.[1] ?? k;
  if (r && r.status === 'sent') {
    return `<div class="banner banner--ok">${ICON.check}<span>You told TrailSense the trail was <b>${esc(label(r.condition))}</b>. Hikers can see it now.</span></div>`;
  }
  if (r && r.status === 'pending') {
    return `<div class="banner banner--info">${ICON.info}<span>Your report (<b>${esc(label(r.condition))}</b>) is saved but TrailSense has not received it yet.</span></div>
      <button class="btn btn--block btn--soft" type="button" data-action="trail-report-retry" data-id="${a.id}" data-condition="${esc(r.condition)}">Send again</button>`;
  }
  if (!a.canReportTrail) return '';
  return `
    <form class="form trailreport" id="trailReportForm" data-id="${a.id}" novalidate>
      <fieldset class="field"><legend>How was the trail? <span class="muted small">Shared with hikers on TrailSense</span></legend>
        <div class="seg seg--wrap">${CONDITIONS.map(([v, l]) => `<label class="seg__opt"><input type="radio" name="condition" value="${v}"><span>${l}</span></label>`).join('')}</div>
        <p class="field__error" data-error-for="condition" role="alert"></p>
      </fieldset>
      <div class="field"><label for="f-trailnote">Note (optional)</label>
        <textarea id="f-trailnote" name="note" maxlength="300" rows="2" placeholder="e.g. fallen tree after the bridge"></textarea>
        <p class="field__error" data-error-for="note" role="alert"></p></div>
      <button class="btn btn--block btn--primary" type="button" data-action="trail-report" data-id="${a.id}">Send trail report</button>
    </form>`;
}

export async function loadConditions(a) {
  if (a.hasStarted || a.status === 'cancelled') return;
  const box = $('#trailConditions');
  try {
    const { conditions } = await api.conditions(a.id);
    if ($('#trailConditions') === box && box) box.innerHTML = conditionsHTML(conditions);
  } catch (e) {
    if (box) box.innerHTML = `<div class="banner banner--info">${ICON.info}<span>${esc(e.message)}</span></div>`;
  }
}

async function send(el, condition, note) {
  return busy(el, async () => {
    const id = Number(el.dataset.id);
    try {
      const res = await api.trailReport(id, condition, note);
      toast(res.message, res.report?.status === 'sent' ? 'ok' : 'error');
      const { detailHTML } = await import('./detail.js');
      const { setSheetHTML } = await import('../ui.js');
      setSheetHTML(detailHTML(res.activity));
    } catch (e) {
      Object.entries(e.fields ?? {}).forEach(([k, m]) => { const p = $(`[data-error-for="${k}"]`); if (p) p.textContent = m; });
      if (!Object.keys(e.fields ?? {}).length) throw e;
    }
  });
}

export const trailActions = {
  'trail-report': (el) => {
    const form = $('#trailReportForm');
    const fd = new FormData(form);
    return send(el, fd.get('condition') ?? '', String(fd.get('note') ?? ''));
  },
  'trail-report-retry': (el) => send(el, el.dataset.condition, ''),
};
