// Renders the real screens (as HTML strings) with sample API data and checks what the user would read.
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.document = { addEventListener() {} };   // ui.js registers a key listener when imported
const { state } = await import('../../public/assets/js/state.js');
const { discoverHTML, locationMatches } = await import('../../public/assets/js/views/discover.js');
const { runningHTML } = await import('../../public/assets/js/views/running.js');
const { clubHTML } = await import('../../public/assets/js/views/club.js');
const { detailHTML } = await import('../../public/assets/js/sheets/detail.js');
const { formHTML } = await import('../../public/assets/js/sheets/form.js');

const future = (days, h = 19) => { const d = new Date(Date.now() + days * 864e5); d.setHours(h, 0, 0, 0); return d.toISOString(); };
const run = (o = {}) => ({
  id: 1, title: 'Saturday Long Run', description: 'Water stop at km 7.', club: { id: 1, name: 'Porto Running Community' }, startsAt: future(3), hasStarted: false,
  city: 'Porto', location: 'Parque da Cidade', distanceKm: 14, paceMin: 330, paceMax: 390, paceLabel: '5:30–6:30', level: 'intermediate',
  capacity: 25, registered: 20, spotsLeft: 5, status: 'published', isOwner: false, isRegistered: false, canRegister: true, blockReason: null,
  match: { score: 88, label: 'Great fit' }, going: ['Miguel Costa', 'Beatriz Lopes'], ...o,
});

function setUser(role) { state.user = { id: 1, name: 'Ana Silva', role, club: role === 'organizer' ? { id: 1, name: 'Porto Running Community' } : null }; }

const NO_FILTERS = { city: '', distance: '', pace: '', level: '', date: '' };

test('location suggestions match only city-name prefixes', () => {
  const cities = ['Gaia', 'Matosinhos', 'Porto'];
  assert.deepEqual(locationMatches(cities, 'ma'), ['Matosinhos']);
  assert.deepEqual(locationMatches(cities, 'po'), ['Porto']);
  assert.deepEqual(locationMatches(cities, 'x'), []);
});

test('the best joinable run is shown as the top pick, the others as cards', () => {
  setUser('runner');
  Object.assign(state.discover, { items: [run({ id: 1, title: 'Best', match: { score: 91, label: 'Great fit' } }), run({ id: 2, title: 'Other', match: { score: 40, label: 'Challenging' } })],
    cities: [], loading: false, error: null, filters: { ...NO_FILTERS }, profile: { isDefault: false } });
  const html = discoverHTML(state);
  assert.ok(html.includes('Top pick for you') && html.includes('91% fit'));
  assert.ok(!html.includes('Good morning') && html.indexOf('Filters') < html.indexOf('Top pick for you'));
  assert.equal((html.match(/class="card"/g) || []).length, 1, 'top pick is not repeated as a card');
  assert.ok(html.includes('Other'));
  state.discover.filters.level = 'intermediate';
  assert.ok(!discoverHTML(state).includes('Top pick'), 'no hero while filtering');
  state.discover.filters = { ...NO_FILTERS };
});

test('a run card shows every metric with its label and unit', () => {
  setUser('runner');
  Object.assign(state.discover, { items: [run()], cities: ['Porto'], loading: false, error: null, filters: { ...NO_FILTERS, level: 'intermediate' }, profile: { isDefault: false } });
  const html = discoverHTML(state);
  assert.ok(html.includes('placeholder="Search location"'));
  assert.ok(!html.includes('class="cover"'), 'run cards do not imply a fictional route preview');
  assert.ok(html.includes('class="card__art card__art--'), 'run cards use the original abstract artwork');
  for (const text of ['Distance', '14 km', 'Pace', '5:30–6:30', 'min/km', 'Level', 'Intermediate', '5 spots', 'left', '20/25', '88', 'Great fit', 'Parque da Cidade', 'Porto Running Community']) {
    assert.ok(html.includes(text), `card should show "${text}"`);
  }
});

test('user-provided text is escaped on every screen (no XSS)', () => {
  const evil = '<img src=x onerror=alert(1)>';
  setUser('runner');
  Object.assign(state.discover, { items: [run({ title: evil, location: evil })], cities: [], loading: false, filters: { ...NO_FILTERS }, profile: { isDefault: false } });
  assert.ok(!discoverHTML(state).includes('<img src=x'), 'discover top pick');
  state.discover.filters.level = 'intermediate';
  assert.ok(!discoverHTML(state).includes('<img src=x'), 'discover card');
  assert.ok(!detailHTML(run({ title: evil, description: evil, going: [evil] })).includes('<img src=x'), 'detail');
  assert.ok(!formHTML(run({ title: evil, location: evil })).includes('<img src=x'), 'edit form');
  state.running = { loading: false, error: null, data: { upcoming: [], past: [{ id: 2, title: evil, clubName: 'c', city: evil, location: evil, startsAt: future(-2), distanceKm: 5, paceLabel: '5:00–6:00', level: 'beginner', attendance: 'attended' }], summary: { joined: 1, attended: 1, attendanceRate: 100, kmThisMonth: 5, monthly: [{ month: '2026-11', km: 5 }] } } };
  assert.ok(!runningHTML(state).includes('<img src=x'), 'my running');
});

test('discover empty and filtered-empty states give a way out', () => {
  setUser('runner');
  Object.assign(state.discover, { items: [], loading: false, error: null, filters: { city: '', distance: '', pace: '', level: 'advanced', date: '' } });
  assert.ok(discoverHTML(state).includes('Clear filters'));
  Object.assign(state.discover.filters, { level: '' });
  assert.ok(discoverHTML(state).includes('No upcoming runs yet'));
});

test('discover error state offers a retry', () => {
  setUser('runner');
  Object.assign(state.discover, { items: [], loading: false, error: 'Network down' });
  const html = discoverHTML(state);
  assert.ok(html.includes('Network down') && html.includes('Try again'));
});

test('call to action matches the run state', () => {
  setUser('runner');
  const cta = (o) => { Object.assign(state.discover, { items: [run(o)], loading: false, error: null, filters: { ...NO_FILTERS, level: 'intermediate' }, profile: { isDefault: false } }); return discoverHTML(state); };
  assert.ok(cta({}).includes('Join run'));
  assert.ok(cta({ isRegistered: true, canRegister: false }).includes('Registered'));
  assert.ok(cta({ canRegister: false, spotsLeft: 0, registered: 25 }).includes('Full'));
  assert.ok(cta({ status: 'cancelled', canRegister: false }).includes('Cancelled'));
});

test('detail sheet: register, cancel and cancelled-run messages', () => {
  setUser('runner');
  const detail = detailHTML(run());
  assert.ok(detail.includes('Join this run'));
  assert.ok(detail.includes('Miguel Costa') && detail.includes('Beatriz Lopes'));
  assert.ok(detailHTML(run({ isRegistered: true, canRegister: false })).includes('Cancel my registration'));
  assert.ok(detailHTML(run({ status: 'cancelled', canRegister: false, isRegistered: true })).includes('was cancelled'));
  assert.ok(detailHTML(run({ canRegister: false, blockReason: 'This run is full.', spotsLeft: 0, registered: 25 })).includes('This run is full.'));
});

test('organizers never see a join button, owners see Manage participants', () => {
  setUser('organizer');
  const html = detailHTML(run({ canRegister: false, isOwner: true, match: null, blockReason: 'Only runners can register for runs.' }));
  assert.ok(!html.includes('Join this run'));
  assert.ok(html.includes('Manage participants'));
});

test('My Running shows a distance lead, participation summary, monthly chart and attendance states', () => {
  setUser('runner');
  const past = (title, attendance) => ({ id: Math.random(), title, clubName: 'c', city: 'Porto', location: 'x', startsAt: future(-3), distanceKm: 5, paceLabel: '5:00–6:00', level: 'beginner', attendance });
  state.running = { loading: false, error: null, data: {
    upcoming: [{ id: 5, title: 'Next', clubName: 'c', city: 'Porto', location: 'x', startsAt: future(2), distanceKm: 8, paceLabel: '5:00–6:00', level: 'beginner', status: 'registered', registered: 3, capacity: 10 },
               { id: 6, title: 'Rained off', clubName: 'c', city: 'Porto', location: 'x', startsAt: future(3), distanceKm: 8, paceLabel: '5:00–6:00', level: 'beginner', status: 'cancelled', registered: 3, capacity: 10 }],
    past: [past('A', 'attended'), past('B', 'missed'), past('C', 'pending')],
    summary: { joined: 11, attended: 6, attendanceRate: 86, kmThisMonth: 12.5, monthly: ['2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'].map((m, i) => ({ month: m, km: i * 3 })) } } };
  const html = runningHTML(state);
  for (const t of ['Joined', '11 <small>runs</small>', 'Attended', '6 <small>runs</small>', 'Attendance', '86%', 'This month', '12.5', 'Attended distance', 'Kilometres per month', 'Attended</span>', 'Missed', 'Awaiting check-in', 'Cancelled', 'Registered']) assert.ok(html.includes(t), t);
});

test('My Running with no history is friendly, attendance shows a dash instead of 0%', () => {
  setUser('runner');
  state.running = { loading: false, error: null, data: { upcoming: [], past: [], summary: { joined: 0, attended: 0, attendanceRate: null, kmThisMonth: 0, monthly: ['2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'].map((month) => ({ month, km: 0 })) } } };
  const html = runningHTML(state);
  assert.ok(html.includes('Discover runs') && html.includes('first run') && html.includes('>–<'));
});

test('club dashboard groups runs and flags attendance still to record', () => {
  setUser('organizer');
  const a = (o) => run({ match: null, isOwner: true, attendance: { present: 0, absent: 0, pending: 0 }, ...o });
  state.club = { loading: false, error: null, list: 'past', data: {
    club: { id: 1, name: 'Porto Running Community', description: '' },
    stats: { upcomingRuns: 1, registrations: 4, attended: 3, fillRate: 20 },
    activities: [a({ id: 1, title: 'Upcoming one' }), a({ id: 2, title: 'Finished one', hasStarted: true, startsAt: future(-1), registered: 4, attendance: { present: 2, absent: 1, pending: 1 } }), a({ id: 3, title: 'Gone', status: 'cancelled' })] } };
  const html = clubHTML(state);
  assert.ok(html.includes('Finished one') && !html.includes('Upcoming one'), 'past tab shows past runs only');
  assert.ok(html.includes('Record attendance') && html.includes('2</b> present') && html.includes('1</b> to record'));
  assert.ok(html.includes('Upcoming (1)') && html.includes('Past (1)') && html.includes('Cancelled (1)'));
  state.club.list = 'cancelled';
  assert.ok(clubHTML(state).includes('Cancelled</span>'));
});

test('create form is empty with sensible defaults; edit form is prefilled', () => {
  setUser('organizer');
  const created = formHTML(null);
  assert.ok(created.includes('New run') && created.includes('Publish run') && !created.includes('Cancel this run'));
  assert.ok(created.includes('type="date"') && created.includes('type="time"') && (created.match(/data-pace-range/g) || []).length === 2);
  assert.equal((created.match(/class="pace-dual"/g) || []).length, 1, 'both handles share one pace rail');
  assert.ok(created.includes('value="345"') && created.includes('value="390"'));
  const edit = formHTML(run({ capacity: 25, registered: 20 }));
  assert.ok(edit.includes('Edit run') && edit.includes('value="Saturday Long Run"') && edit.includes('value="330"') && edit.includes('20 already registered') && edit.includes('Cancel this run'));
});

// ---------- Assignment 3: trail runs with TrailSense ----------
const { conditionsHTML, reportHTML } = await import('../../public/assets/js/sheets/trail.js');
const trail = { id: 3, name: 'Trilho do Castelo', url: 'https://trailsense.example/index.php?r=trail&id=3' };

test('trail run: card chip and detail block appear only for trail runs', () => {
  setUser('runner');
  Object.assign(state.discover, { items: [run({ trail }), run({ id: 2, title: 'Road run' })], cities: ['Porto'], loading: false, error: null,
    filters: { ...NO_FILTERS, level: 'intermediate' }, profile: { isDefault: false } });   // filtering: every run is a card
  const html = discoverHTML(state);
  state.discover.filters = { ...NO_FILTERS };
  assert.equal((html.match(/Trail run · Trilho do Castelo/g) || []).length, 1, 'chip only on the trail run');
  assert.ok(detailHTML(run({ trail })).includes('Open this trail on TrailSense'));
  assert.ok(!detailHTML(run()).includes('trailbox'), 'no block for road runs');
});

test('trail run: TrailSense verdict shows level as text (not only colour) and the risky factors with their precaution', () => {
  const html = conditionsHTML({ state: 'ok', level: 'caution', complete: true, sunset: '17:06', window: { start: '09:00', duration: 55 },
    verdict: { title: 'Go prepared', reason: 'IPMA yellow warning.' },
    factors: [{ label: 'Rain', status: 'caution', observed: '3 mm', precaution: 'Pack a jacket.' }, { label: 'Wind', status: 'ok', observed: '', precaution: '' },
      { label: 'Fire risk', status: 'pending', observed: 'not published yet', precaution: '' }] });
  assert.ok(html.includes('Go prepared') && html.includes('Caution'), 'verdict as words');
  assert.ok(html.includes('09:00–09:55'));
  assert.ok(html.includes('Pack a jacket.'));
  assert.ok(!html.includes('Wind') && !html.includes('Fire risk'), 'ok and pending factors are not listed');
  assert.ok(conditionsHTML({ state: 'unavailable', message: 'TrailSense is not answering right now.' }).includes('not answering'));
});

test('trail run: report form, pending report with retry, sent report', () => {
  assert.ok(reportHTML(run({ trail, canReportTrail: true, trailReport: null })).includes('How was the trail?'));
  assert.equal(reportHTML(run({ trail, canReportTrail: false, trailReport: null })), '');
  assert.ok(reportHTML(run({ trail, trailReport: { condition: 'muddy', status: 'pending' } })).includes('Send again'));
  assert.ok(reportHTML(run({ trail, trailReport: { condition: 'muddy', status: 'sent' } })).includes('Hikers can see it now'));
  const evil = '<img src=x onerror=alert(1)>';
  assert.ok(!detailHTML(run({ trail: { ...trail, name: evil } })).includes('<img src=x'), 'trail name escaped');
});
