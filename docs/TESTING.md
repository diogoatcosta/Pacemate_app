# Testing

Run everything: `./scripts/test.sh` (creates/wipes its own `pacemate_test` database; refuses any DB name without "test").

| Layer | Where | What |
|---|---|---|
| Unit (PHP) | tests/Unit | pace parsing, match score, registration rules, date ranges, form validation |
| Integration (PHP + PostgreSQL) | tests/Integration | filters, registration/capacity, attendance, activity management, progress/monthly km, auth, schema constraints |
| HTTP (real server) | tests/Http | login/roles/CSRF/security headers, both critical flows, organizer isolation, **concurrent registrations** |
| JavaScript | tests/js | formatting, XSS escaping, screen rendering for all states (`node --test tests/js/*.test.mjs`) |
| Browser (optional) | tests/e2e/smoke.py | real Chromium at 360px, runner and organizer flows |

| **Integration with TrailSense (A3)** | tests/Unit/TrailRunWindowTest, TrailSenseContractTest · tests/Integration/TrailIntegrationTest · tests/Http/PartnerAndTrailApiTest · tests/e2e/cross_system.php | contract (recorded TrailSense answers), TrailSense down/500/garbage/404, retries without duplicates, permissions, partner API auth (401/403), no personal data, regressions — strategy in `docs/INTEGRATION.md` §5 |

Last run (11 Dec 2026): 163 PHP tests + 25 JS tests passing; cross-system e2e: 15 checks passing. Browser smoke (A2) last ran with 16 checks passing.

```text
$ ./scripts/test.sh
163 passed, 0 failed

JavaScript tests:
25 passed, 0 failed

$ php tests/e2e/cross_system.php http://localhost:8001 http://localhost:8000
All cross-system checks passed.

Browser smoke:
All 16 browser checks passed.
```

## Manual checklist (before the demo)
- [ ] Runner: log in, filter by city and level, clear filters, open a run, join, see it in My Running, cancel.
- [ ] Runner: type a city prefix (for example `ma`), choose the matching suggestion, and verify run details show participant names.
- [ ] Discover: scroll the run list; the sticky result/filter bar stays opaque and does not reveal content underneath it.
- [ ] Runner: Profile → move the pace slider → Save → fit scores change.
- [ ] Organizer: create/edit a run, move both handles on the single pace rail, confirm `min/km` readouts update and crossing handles keeps the range valid.
- [ ] Organizer: create a run with a wrong value (see inline error), fix it, publish, see it in Discover.
- [ ] Organizer: open Participants of "Friday Night 5K", mark attendance, save; log in as Ana and see it in My Running.
- [ ] Organizer: edit a run, try lowering capacity below registered runners, cancel a run; check Ana sees "Cancelled".
- [ ] A3: Organizer creates a run, searches "Valongo" in Trail, picks a trail, publishes; the card shows "Trail run · …".
- [ ] A3: Runner opens an upcoming trail run: TrailSense verdict with time window; Ana opens "Sunday Trail Run: Castelo" (My Running → past) and sends a trail report.
- [ ] A3: On TrailSense, the trail page lists the PaceMate run and shows the report "via PaceMate".
- [ ] Phone width (360px) and desktop: no sideways scroll. Keyboard: Tab, Enter on cards, Esc closes sheets.
