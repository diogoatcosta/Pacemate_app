/* format.js — pure helpers: dates, pace, numbers, labels. No DOM, so they are unit-tested in node. */

export const pad = (n) => String(n).padStart(2, '0');

/** 345 -> "5:45" (seconds per km to m:ss) */
export const fmtPace = (sec) => `${Math.floor(sec / 60)}:${pad(Math.round(sec % 60))}`;

/** "5:45" -> 345. NaN when it is not a valid m:ss between 2:00 and 15:00. */
export function parsePace(text) {
  const m = /^\s*(\d{1,2}):([0-5]\d)\s*$/.exec(String(text ?? ''));
  if (!m) return NaN;
  const sec = Number(m[1]) * 60 + Number(m[2]);
  return sec >= 120 && sec <= 900 ? sec : NaN;
}

/** "545" or "5.45" typed quickly -> "5:45". Anything else is returned untouched. */
export function autoPace(text) {
  const t = String(text ?? '').trim();
  const m = /^(\d{1,2})[.,]?([0-5]\d)$/.exec(t);
  return m ? `${m[1]}:${m[2]}` : t;
}

export const kmLabel = (km) => `${Number(km.toFixed(1))} km`;
export const plural = (n, one, many = `${one}s`) => `${n} ${n === 1 ? one : many}`;
export const LEVELS = ['beginner', 'intermediate', 'advanced'];
export const levelLabel = (l) => ({ beginner: 'Beginner', intermediate: 'Intermediate', advanced: 'Advanced' }[l] ?? l);
export const levelIndex = (l) => Math.max(0, LEVELS.indexOf(l)) + 1; // 1..3 for the little level bars

const sameDay = (a, b) => a.toDateString() === b.toDateString();
const dayDiff = (a, b) => Math.round((new Date(a.getFullYear(), a.getMonth(), a.getDate()) - new Date(b.getFullYear(), b.getMonth(), b.getDate())) / 864e5);

export const timeLabel = (iso) => new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
export const shortDate = (iso) => new Date(iso).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' });
export const longDate = (iso) => new Date(iso).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' });
export const whenLabel = (iso) => `${shortDate(iso)} · ${timeLabel(iso)}`;

/** Big calendar badge: { day: '14', month: 'NOV', weekday: 'Sat' } */
export function dateBadge(iso) {
  const d = new Date(iso);
  return {
    day: String(d.getDate()),
    month: d.toLocaleDateString('en-GB', { month: 'short' }).toUpperCase(),
    weekday: d.toLocaleDateString('en-GB', { weekday: 'short' }),
  };
}

/** "Today", "Tomorrow", "In 3 days", "Yesterday", "5 days ago" */
export function relativeDay(iso, now = new Date()) {
  const d = new Date(iso);
  const diff = dayDiff(d, now);
  if (sameDay(d, now)) return d > now ? 'Today' : 'Earlier today';
  if (diff === 1) return 'Tomorrow';
  if (diff === -1) return 'Yesterday';
  return diff > 0 ? `In ${diff} days` : `${-diff} days ago`;
}

/** "2026-11" -> "Nov" */
export const monthShort = (ym) => new Date(`${ym}-01T12:00:00`).toLocaleDateString('en-GB', { month: 'short' });

export const initialOf = (name) => (String(name ?? '').trim()[0] || '?').toUpperCase();

/** Date + time inputs <-> ISO string. */
export function toInputs(iso) {
  const d = new Date(iso);
  return { date: `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`, time: `${pad(d.getHours())}:${pad(d.getMinutes())}` };
}
export function fromInputs(date, time) {
  const d = new Date(`${date}T${time}`);
  return Number.isNaN(d.getTime()) ? null : d.toISOString();
}

/** Share of places taken, 0-100. */
export const fillPct = (registered, capacity) => (capacity > 0 ? Math.min(100, Math.round((registered / capacity) * 100)) : 0);
/** ok / warm / full: used for colours AND words, never colour alone. */
export const fillTone = (pct) => (pct >= 100 ? 'full' : pct >= 80 ? 'warm' : 'ok');
