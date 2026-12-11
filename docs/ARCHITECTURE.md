# Architecture — PaceMATE

Layered architecture, as decided in ADR-002. Stack: PHP + PostgreSQL + vanilla JS on Apache (FEUP).

```
browser (HTML/CSS/JS ES modules)
   │  JSON over HTTP  (api.php?route=/activities ...)
public/api.php ── Core\Router ──► Controllers ──► Services ──► Repositories ──► PostgreSQL
                                                   │
                                                   └─► Domain (pure rules: pace, match score, registration rules, date ranges)
```

## Folder structure
```
public/            web root: index.php (app shell), login.php, api.php (JSON API), assets/{css,js,img}
src/Core/          Config, Database (PDO), Request, Router, Session, Http (security headers), AppException
src/Controllers/   AuthController, ActivityController, RunnerController, OrganizerController
src/Services/      AuthService, ActivityService (+Validator), RegistrationService, AttendanceService, ProgressService, ProfileService
src/Repositories/  UserRepository, ActivityRepository, RegistrationRepository, AttendanceRepository, ProfileRepository
src/Domain/        Catalog, Pace, MatchScore, RegistrationRules, DateRange   (the "models": rules without database)
src/Views/         app.php, login.php, error.php  (markup only, no SQL)
src/App.php        composition root: builds the layers and lists every route
config/            config.example.php  (config.local.php is git-ignored)
db/                schema.sql, seed.sql
scripts/           setup.sh, serve.sh, test.sh
tests/             Unit/, Integration/, Http/, js/, e2e/
docs/              this file, DECISIONS.md, TESTING.md
public/assets/js/  main.js (navigation + action routing), api.js, state.js, ui.js, format.js,
                   views/{discover,running,club,profile}.js, sheets/{detail,filters,form,people,help}.js
```

## Responsibilities
- **Controllers** read the request, check login/role, call one service, return JSON. No rules, no SQL.
- **Services** hold business rules and validation and decide transactions (e.g. `RegistrationService` locks the activity row so capacity is never exceeded).
- **Repositories** are the only place with SQL (PDO, parameterised).
- **Domain** is pure PHP: easy to unit test.
- **Errors**: services throw `AppException(status, message, fieldErrors)`; the router turns it into JSON. Unexpected errors are logged and the user sees a generic message.

## API (all JSON; non-GET requests must send `Content-Type: application/json`)
| Method + route | Who | Purpose |
|---|---|---|
| POST /auth/register, /auth/login, /auth/logout · GET /auth/me | all | accounts and session |
| GET /activities?city=&distance=&pace=&level=&date=&sort= | logged in | Discover (US01, US02) |
| GET /activities/{id} | logged in | details (US03) |
| POST /activities/{id}/registrations · DELETE /activities/{id}/registrations/me | runner | join / cancel (US04) |
| GET /me/running · GET, PUT /me/profile | runner | My Running (US05, US06), Pace fit preferences (US12) |
| GET /organizer/club · POST /activities · PATCH /activities/{id} · POST /activities/{id}/cancel | organizer (owner) | manage runs (US07, US08, US11) |
| GET /activities/{id}/participants · PUT .../attendance · DELETE .../participants/{userId} | organizer (owner) | participants and attendance (US09, US10) |
| GET /trailsense/trails?q= | organizer | A3: TrailSense trail picker (US13) |
| GET /activities/{id}/conditions | logged in | A3: TrailSense risk verdict for an upcoming trail run (US14) |
| POST /activities/{id}/trail-report | participant or organizer | A3: send the trail report to TrailSense (US15) |
| GET /partner/v1/trail-runs?trail_id=&limit= | **partner key**, no session | A3: Partner API v1 for TrailSense (US16) — see `docs/PARTNER_API.md` |

## Integration with TrailSense (Assignment 3)
`src/Integrations/TrailSenseClient.php` is the only code that calls TrailSense (curl, 2 s connect / 5 s total timeout, GET answers cached
in the system temp folder, never throws: returns a `TrailSenseResponse`). `src/Services/TrailService.php` holds the rules (what a failure
means for the user). `src/Controllers/TrailController.php` (screens) and `PartnerController.php` (partner API). Design and decisions:
`docs/INTEGRATION.md`.

## Frontend
One module per screen; `main.js` routes every `data-action` click to a function. Screens are plain template functions that return HTML strings (all user text goes through `esc()`), so they are unit-tested in node. Bottom sheets (details, filters, forms, participants) trap focus and close with Esc. Run cards are data-first; the location picker suggests only city names that start with the typed prefix. The sign-in route mark is inline SVG, with no external image or font requests.

## Data model
See `SPEC.md` §8 and `db/schema.sql`: users, clubs, activities, registrations, attendance, runner_profiles; Assignment 3 adds
`activities.trail_id` + `trail_name` (TrailSense trail, both or neither) and `trail_reports` (one per person and run, `pending`/`sent`, unique `external_id`). Key rules enforced by the database: unique email (case-insensitive), one club per organizer, **one active registration per runner and activity** (partial unique index), one attendance row per registration, CHECKs on pace/distance/capacity/status, no deletes of rows with history (`ON DELETE RESTRICT`).

## Deployment
Assignment 3: PaceMate runs on alwaysdata next to TrailSense — see [DEPLOY_ALWAYSDATA.md](DEPLOY_ALWAYSDATA.md). The FEUP steps below still work for a copy inside the FEUP network.

### FEUP (Apache + PHP + PostgreSQL)
FEUP's PostgreSQL database is shared: do not run the schema against `public`, because its tables belong to multiple users.

1. In phpPgAdmin, select your assigned database, open SQL, and create a private schema with `CREATE SCHEMA "PaceMate";`.
2. In the same database, run `SET search_path TO "PaceMate";` followed by the full contents of `db/schema.sql` in the same SQL submission. For demo data, run `SET search_path TO "PaceMate";` followed by `db/seed.sql` as a separate submission. These scripts only affect tables in the private schema when the search path is set correctly.
3. Create `config/config.local.php` from the example and set `DB_HOST` to `db.fe.up.pt`, `DB_PORT` to `5432`, `DB_NAME` and `DB_USER` to the values FEUP assigned, `DB_SCHEMA` to `PaceMate`, and `DB_PASSWORD` to your current password. Keep this file private and do not upload a local copy containing credentials.
4. Upload the project (FileZilla). Either point the web root at `public/`, or upload the whole folder and open `.../public/` (the root `.htaccess` blocks `src`, `config`, `db`, `tests`, `docs`).

5. **Assignment 3 — existing database:** run `SET search_path TO "PaceMate";` followed by `db/migrations/001_trailsense_integration.sql`
   (adds the trail columns and `trail_reports`, keeps all data). Then add to `config/config.local.php`: `TRAILSENSE_API_URL`,
   `TRAILSENSE_API_KEY`, `PARTNER_KEY_TRAILSENSE` and `APP_PUBLIC_URL` (see `config/config.example.php` and `docs/INTEGRATION.md` §6).
   Check that the FEUP server can call TrailSense: `php tests/e2e/cross_system.php <PaceMate URL> <TrailSense URL>`.

`DB_SCHEMA` defaults to `public` for local development. The application sets its PostgreSQL search path to exactly the configured schema and refuses to start if that schema does not exist.
