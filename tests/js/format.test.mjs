// Run with: node --test tests/js
import test from 'node:test';
import assert from 'node:assert/strict';
import { fmtPace, parsePace, autoPace, kmLabel, plural, fillPct, fillTone, dateBadge, relativeDay, monthShort, initialOf, toInputs, fromInputs, levelIndex } from '../../public/assets/js/format.js';
import { esc } from '../../public/assets/js/escape.js';

test('pace is shown as m:ss', () => {
  assert.equal(fmtPace(345), '5:45');
  assert.equal(fmtPace(360), '6:00');
  assert.equal(fmtPace(245), '4:05');
});

test('pace text is parsed and validated like the server does', () => {
  assert.equal(parsePace('5:45'), 345);
  assert.equal(parsePace(' 6:00 '), 360);
  for (const bad of ['', 'abc', '5:75', '5.45', '1:00', '16:00', null, undefined]) assert.ok(Number.isNaN(parsePace(bad)), String(bad));
});

test('typing 545 or 5.45 becomes 5:45; other text is left alone', () => {
  assert.equal(autoPace('545'), '5:45');
  assert.equal(autoPace('5.45'), '5:45');
  assert.equal(autoPace('630'), '6:30');
  assert.equal(autoPace('5:45'), '5:45');
  assert.equal(autoPace('abc'), 'abc');
});

test('numbers read naturally', () => {
  assert.equal(kmLabel(5), '5 km');
  assert.equal(kmLabel(7.5), '7.5 km');
  assert.equal(plural(1, 'spot'), '1 spot');
  assert.equal(plural(3, 'spot'), '3 spots');
  assert.equal(plural(0, 'runner'), '0 runners');
});

test('places taken: percentage and tone (colour is never the only signal)', () => {
  assert.equal(fillPct(5, 20), 25);
  assert.equal(fillPct(20, 20), 100);
  assert.equal(fillPct(25, 20), 100, 'never above 100');
  assert.equal(fillPct(0, 0), 0, 'no division by zero');
  assert.equal(fillTone(79), 'ok');
  assert.equal(fillTone(80), 'warm');
  assert.equal(fillTone(100), 'full');
});

test('dates: badge, relative day, month names', () => {
  const b = dateBadge('2026-11-14T09:00:00');
  assert.equal(b.day, '14'); assert.equal(b.month, 'NOV'); assert.equal(b.weekday, 'Sat');
  const now = new Date('2026-11-10T12:00:00');
  assert.equal(relativeDay('2026-11-10T19:00:00', now), 'Today');
  assert.equal(relativeDay('2026-11-11T09:00:00', now), 'Tomorrow');
  assert.equal(relativeDay('2026-11-13T09:00:00', now), 'In 3 days');
  assert.equal(relativeDay('2026-11-09T09:00:00', now), 'Yesterday');
  assert.equal(relativeDay('2026-11-05T09:00:00', now), '5 days ago');
  assert.equal(monthShort('2026-11'), 'Nov');
});

test('date and time inputs round-trip', () => {
  const iso = fromInputs('2026-11-14', '09:30');
  assert.deepEqual(toInputs(iso), { date: '2026-11-14', time: '09:30' });
  assert.equal(fromInputs('', ''), null);
});

test('small helpers', () => {
  assert.equal(initialOf('ana silva'), 'A');
  assert.equal(initialOf(''), '?');
  assert.equal(levelIndex('beginner'), 1);
  assert.equal(levelIndex('advanced'), 3);
});

test('esc() neutralises HTML so user text can never run as code', () => {
  assert.equal(esc('<img src=x onerror=alert(1)>'), '&lt;img src=x onerror=alert(1)&gt;');
  assert.equal(esc('"quoted" & \'single\''), '&quot;quoted&quot; &amp; &#39;single&#39;');
  assert.equal(esc(null), '');
  assert.equal(esc(42), '42');
});
