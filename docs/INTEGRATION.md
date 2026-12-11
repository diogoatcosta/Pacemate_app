# TrailSense × PaceMate — integration (Assignment 3)

> Same file in both repositories (`docs/INTEGRATION.md`). Path chosen: **Integration** — two products stay separate and
> make each other stronger through REST APIs, and the combined flow is visible in both user interfaces.

## 1. Why these two products

| | TrailSense | PaceMate |
|---|---|---|
| Users | hikers and hiking-club organizers | runners and running-club organizers |
| Strength | trails (real OSM routes), **risk check for a time window** (Open-Meteo, IPMA warnings, fire risk, daylight), trail condition reports | **clubs, group runs, sign-ups with capacity, attendance** |
| Gap | knows the trail, but not who else is on it; few reports outside hiking season | runners leave the city for **trail runs** but PaceMate knows nothing about trails or the weather risk there |

Together: **trail running in the Serras do Porto, done safely and with a group.**
- PaceMate gets TrailSense's trails and its rule-based risk verdict, without building a weather engine.
- TrailSense gets club runs on its trail pages and a new source of fresh trail reports: **runners become sensors for hikers**.
  A "closed" report sent from PaceMate changes the risk verdict hikers see for that trail.

## 2. The combined flow (what the demo shows)

1. **Organizer (PaceMate)** creates a run and picks a trail from TrailSense (search box in the form). PaceMate's server checks the trail with TrailSense and stores the trail id + a snapshot of its name.
2. **Runner (PaceMate)** opens the run: the card says *Trail run · Trilho do Castelo*, and the details show TrailSense's verdict for the run window (start time → start + distance × slowest pace × 1.15), with the factors to watch and their precautions.
3. **Hiker (TrailSense)** opens the trail page: a new section *Club trail runs here · PaceMate* lists the upcoming club runs on that trail (places left, pace, level) with a link that opens the run in PaceMate (`index.php?run=ID`, kept through the login).
4. **After the run (PaceMate)** a participant (or the organizer) answers *How was the trail?* → PaceMate sends it to TrailSense.
5. **Hiker (TrailSense)** sees the report on the trail page, marked *via PaceMate*; if it says *closed*, the risk check for that trail turns into a warning.

```
            Browser (PaceMate UI)                               Browser (TrailSense UI)
                    │ session cookie                                     │ session cookie
                    ▼                                                    ▼
   ┌───────────────────────────────┐   GET /api/v1/trails…          ┌───────────────────────────────┐
   │ PaceMate (PHP, PostgreSQL)     │ ─────────────────────────────▶ │ TrailSense (PHP, PostgreSQL)   │
   │  TrailSenseClient              │   GET /trails/{id}/conditions   │  Public API v1 (read, no key)  │
   │                                │   POST /trails/{id}/reports ◀── key required (Bearer)          │
   │  Partner API v1 (key required) │ ◀───────────────────────────── │  PaceMateClient                │
   │  GET /partner/v1/trail-runs    │   Authorization: Bearer <key>   │                                │
   └───────────────────────────────┘                                 └───────────────────────────────┘
```
The browsers never call the other system directly: each server calls the other one, so keys stay on the servers and the CSP/CORS rules of each app are unchanged.

## 3. APIs

### 3.1 TrailSense API v1 (used by PaceMate)
Base: `https://<trailsense>/api/v1` (fallback without URL rewriting: `/index.php?r=api&path=/trails/3`). Full spec: TrailSense `docs/API.md` + `docs/openapi.yaml`.

| Method & path | Auth | Used by PaceMate for |
|---|---|---|
| `GET /trails?q=` | none (public) | trail picker in the run form |
| `GET /trails/{id}` | none | checking the trail exists + its name when a run is saved |
| `GET /trails/{id}/conditions?date=YYYY-MM-DD&start=HH:MM&duration=30..720` | none | verdict on an upcoming trail run |
| **`POST /trails/{id}/reports`** (new) | **partner key** | trail report after a run |

`POST /trails/{id}/reports` — request:
```http
POST /api/v1/trails/3/reports
Authorization: Bearer <PaceMate's key>        (X-API-Key: <key> also accepted)
Content-Type: application/json

{"condition": "muddy", "note": "Slippery descent after km 3.",
 "reporter_name": "Ana S. · Porto Running Community", "external_id": "pm-a18-u1"}
```
Responses: `201` created · `200` same `external_id` already received (idempotent replay, body has `"replayed": true`, nothing new stored) ·
`400` body is not JSON · `401` no key · `403` unknown key · `404` trail not found · `405` other method · `409` `external_id` already used for another trail ·
`415` not `application/json` · `422` invalid fields (`error.fields` has one message per field) · `500` internal.
```json
{"data": {"id": 41, "trail": {"id": 3, "name": "Trilho do Castelo", "link": "…"}, "condition": "muddy", "note": "…",
          "reporter_name": "Ana S. · Porto Running Community", "source": "pacemate", "external_id": "pm-a18-u1",
          "reported_at": "2026-12-11 22:37:59+00", "replayed": false}}
```

### 3.2 PaceMate Partner API v1 (used by TrailSense) — new
Base: `https://<pacemate>/api.php?route=` (PaceMate works without URL rewriting on FEUP). Spec: PaceMate `docs/PARTNER_API.md`.

`GET /partner/v1/trail-runs[&trail_id=N][&limit=1..50]` — header `Authorization: Bearer <key>` (or `X-API-Key`). No session cookie is created.
```json
{"api_version": "1", "partner": "trailsense", "count": 1, "data": [{
  "id": 20, "title": "Trail Run: Serras do Porto (Castelo loop)", "club": {"name": "Porto Running Community"},
  "starts_at": "2026-12-13T09:00:00+00:00", "city": "Valongo", "meeting_point": "Trilho do Castelo start, Valongo",
  "distance_km": 5.8, "pace": {"min_sec_per_km": 390, "max_sec_per_km": 450, "label": "6:30–7:30"}, "level": "intermediate",
  "capacity": 15, "spots_left": 11, "trail": {"id": 3, "name": "Trilho do Castelo"},
  "link": "https://<pacemate>/index.php?run=20"}]}
```
Only upcoming, published runs that have a trail. **No personal data** (no participant names or e-mails). Errors: `400` bad `trail_id`/`limit`, `401`, `403`, `404`, all as `{"error": {"status": …, "message": "…"}}` — the same error shape as TrailSense, so both sides parse errors the same way.

### 3.3 Authentication between systems
- One secret key **per direction**, at least 16 characters, generated with `php -r "echo bin2hex(random_bytes(24));"`, kept only in each server's config (git-ignored) or environment variables.
  - Key A — PaceMate → TrailSense writes: TrailSense `partner_keys.pacemate` / `PARTNER_KEY_PACEMATE` = PaceMate `TRAILSENSE_API_KEY`.
  - Key B — TrailSense → PaceMate reads: PaceMate `PARTNER_KEY_TRAILSENSE` = TrailSense `pacemate.api_key` / `PACEMATE_API_KEY`.
- Compared with `hash_equals` (constant time). Over HTTPS in production. Both `Authorization: Bearer` and `X-API-Key` are accepted, because some Apache/PHP-FPM setups drop the `Authorization` header.
- Why keys and not OAuth: two servers we control, no end user delegates access; a key per partner is simple, revocable (change it on both sides) and enough for the risk. Read endpoints of TrailSense stay public (as in A2); only writes need a key.

### 3.4 Versioning
- Both APIs are under `v1` in the path (`/api/v1`, `/partner/v1`); TrailSense also sends `X-API-Version: 1`.
- Rule: inside v1 we only **add** (new fields, new endpoints). Removing or renaming a field, or changing its meaning, means `v2` next to `v1` until the other side moved.
- Both clients ignore fields they do not know and check only the fields they use (consumer-driven contract, §5).

## 4. Data and consistency decisions
- **No shared database.** Each system owns its data; ids from the other system are stored as plain values (PaceMate `activities.trail_id`) — no foreign key is possible across systems.
- **Snapshot of the trail name** (`activities.trail_name`): lists and cards work while TrailSense is down. The id must be checked with TrailSense when it is set or changed (404 → validation error, TrailSense down → 503 “try again or publish without a trail”). Editing a run without changing its trail does not call TrailSense.
- **Trail deleted on TrailSense later** → the run keeps its name; the conditions block says *This trail is no longer on TrailSense*.
- **Reports**: stored in PaceMate first (`trail_reports`, status `pending`), then sent. `external_id = pm-a<activity>-u<user>` is stable, so a retry after a timeout cannot create a duplicate on TrailSense (unique `(source, external_id)`). One report per person and run (unique in PaceMate). TrailSense stores partner reports with `user_id = NULL`, `source = 'pacemate'`, `reporter_name` (first name + initial + club: no full names leave PaceMate).
- **Run cancelled / full on PaceMate** → TrailSense shows the live answer (cancelled runs are not returned; `spots_left = 0` shows *Full*). TrailSense caches PaceMate answers for 5 minutes, so places can be up to 5 minutes old (said on the page).

## 5. Testing strategy and results
What can break when two systems talk, how we test it, and why:

| Risk | How it is tested | Where |
|---|---|---|
| **Contract** drift (a field renamed/removed) | Consumer-driven contract tests on answers **recorded from the real other system** (`tests/fixtures/trailsense-*.json` in PaceMate, `tests/fixtures/pacemate-trail-runs.json` in TrailSense): every field the consumer reads is checked for presence and type; items that break the contract are dropped, the rest is shown | PaceMate `tests/Unit/TrailSenseContractTest.php`; TrailSense `tests/Unit/PaceMateIntegrationTest.php` |
| Other system **down / 5xx / slow / sends garbage** | Fake transport (unit) and **stub servers** that can be switched to `error`, `slow` (6 s) or `garbage` (HTTP tests): pages still load (200), a clear message is shown, the slow case gives up after ~4 s | TrailSense `tests/Http/PaceMateTrailRunsTest.php`; PaceMate `tests/Integration/TrailIntegrationTest.php`, `tests/Http/PartnerAndTrailApiTest.php` |
| Data on **one side only** / inconsistent | trail id that does not exist (404 → 422, nothing saved), trail deleted later (`trail-missing`), `external_id` reused for another trail (409), snapshot kept when TrailSense is down, stale cache shown and marked | same files |
| **Authentication** between systems | no key 401, wrong key 403, right key 200/201, header fallback, nothing stored on refusal, no session cookie for partners, CSRF rule still applies to the new PaceMate POST | TrailSense `tests/Http/PartnerApiTest.php`; PaceMate `tests/Http/PartnerAndTrailApiTest.php` |
| **Retries and duplicates** | report kept as `pending` when TrailSense is down, re-sent later with the same `external_id`; TrailSense replay returns 200 and stores once | PaceMate `TrailIntegrationTest`; TrailSense `PartnerApiTest` |
| **Privacy** | partner API never returns names/e-mails; reporter name shortened | PaceMate `PartnerAndTrailApiTest`, `TrailRunWindowTest` |
| **Regressions** | the full A2 suites still run on every change; schema migration tested on a release-1 database; runs without a trail never call TrailSense; read-only TrailSense endpoints unchanged | all suites |
| **Combined flow end to end** | `tests/e2e/cross_system.php` (in PaceMate) drives both running systems: publish trail run → verdict → run listed on TrailSense → report → visible on TrailSense → keys enforced | run by hand, locally or online |

Results (11 Dec 2026, local run with PHP 8.3 + PostgreSQL 16):
- TrailSense: **198 passed, 0 failed** (175 from A2 + 23 new).
- PaceMate: **163 PHP passed, 0 failed** (129 from A2 + 34 new) and **25 JavaScript passed** (22 + 3).
- Cross-system e2e with both apps running: **all 15 checks passed**.

How the LLM was used for testing: Claude proposed the risk list above and wrote the tests from it; every test was run and its real output read (two expectations in the first draft were wrong — a rounding in the run-window duration and a top-pick card in the JS test — and were corrected after checking the code, not by weakening the test).

## 6. Configuration

| Setting | TrailSense (`config/config.php` or env) | PaceMate (`config/config.local.php` or env) |
|---|---|---|
| Other system's URL | `pacemate.api_url` / `PACEMATE_API_URL` = `https://<pacemate>/api.php` | `TRAILSENSE_API_URL` = `https://<trailsense>/api/v1` (default: live TrailSense; `off` disables) |
| Key to call the other system | `pacemate.api_key` / `PACEMATE_API_KEY` (= key B) | `TRAILSENSE_API_KEY` (= key A) |
| Key the other system uses to call me | `partner_keys.pacemate` / `PARTNER_KEY_PACEMATE` (= key A) | `PARTNER_KEY_TRAILSENSE` (= key B) |
| Public URL for links | — (from the request) | `APP_PUBLIC_URL` (optional; e.g. `https://<pacemate-account>.alwaysdata.net`) |

Database changes: TrailSense migration `007_partner_reports.sql` (applied automatically on the next request). PaceMate `db/migrations/001_trailsense_integration.sql` (run once on an existing database; fresh installs already have it in `db/schema.sql`).

## 7. Known limits
- Places shown on TrailSense can be up to 5 minutes old (cache); conditions in PaceMate up to 15 minutes.
- Forecasts exist only ~16 days ahead: further runs show *Some data is not available yet*.
- A report refused by TrailSense with a 4xx stays `pending` in PaceMate with the reason shown; there is no background retry job (the user taps *Send again*).
- Keys are shared secrets: rotating one needs a change on both servers at the same time.
