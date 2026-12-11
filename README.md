# PaceMate — Discover. Join. Run.

Web app that connects runners and running clubs (ISA Assignment 2 — MVP). PHP + PostgreSQL + vanilla JavaScript.

## Run it locally (3 commands)
Needs PHP 8.1+ and PostgreSQL running (Mac: `brew install php postgresql@16 && brew services start postgresql@16`).

```bash
./scripts/setup.sh      # creates database "pacemate", tables and demo data
./scripts/serve.sh      # starts the app
# open http://localhost:8000
```
If PostgreSQL needs a password or a different user, copy `config/config.example.php` to `config/config.local.php` and edit it (and export `DB_USER` / `DB_PASSWORD` when running the scripts).
Start over any time with `./scripts/setup.sh --reset`.

## Demo accounts (password `pacemate123`)
| Role | Email |
|---|---|
| Runner | ana.runner@example.com (has upcoming runs, history, progress) |
| Organizer | sofia.organizer@example.com (Porto Running Community) |
| Organizer | rui.organizer@example.com (Matosinhos Runners) |

On the login page the "Runner" and "Organizer" buttons log in with one tap.
New accounts can register as a runner or organizer; organizer registration creates a club.

## Features
Runner: discover and filter runs (prefix-search location, distance, pace, level, date), Pace fit score, details with participant names, join/cancel with capacity checks, My Running (upcoming, past, joined/attended/attendance rate/km this month, monthly chart), profile preferences.
Trail runs (Assignment 3): organizers pick a TrailSense trail; runners see TrailSense's risk verdict before the run and report the trail after it.
Organizer: dashboard, create/edit/cancel runs with pace range sliders, participants, record attendance, remove participants.

## Assignment 3 — integration with TrailSense
PaceMate and TrailSense (hiking trails + weather risk check) work together through REST APIs: organizers put runs on TrailSense trails,
runners see TrailSense's risk verdict for the run, TrailSense shows the club runs on its trail pages, and after a run participants send
a trail report that hikers see. Design, APIs, tests, configuration: **[docs/INTEGRATION.md](docs/INTEGRATION.md)** ·
Partner API: [docs/PARTNER_API.md](docs/PARTNER_API.md) · stories US13–US16 in `SPEC.md`.

Settings (env or `config/config.local.php`): `TRAILSENSE_API_URL` (default: the live TrailSense; `off` disables), `TRAILSENSE_API_KEY`,
`PARTNER_KEY_TRAILSENSE`, `APP_PUBLIC_URL`. Existing database: run `db/migrations/001_trailsense_integration.sql` once.
Both apps locally: TrailSense on :8000, PaceMate on :8001, then `php tests/e2e/cross_system.php http://localhost:8001 http://localhost:8000`.

## Tests
`./scripts/test.sh` (see `docs/TESTING.md`). Docs: `SPEC.md`, `CLAUDE.md`, `docs/ARCHITECTURE.md`, `docs/DECISIONS.md`.

## Deploy
alwaysdata (Assignment 3, next to TrailSense): [docs/DEPLOY_ALWAYSDATA.md](docs/DEPLOY_ALWAYSDATA.md) · FEUP: last section of `docs/ARCHITECTURE.md`.
Existing or new database on any server: `php scripts/install.php` (tables, migrations, demo data if empty).
