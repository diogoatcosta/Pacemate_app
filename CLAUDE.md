# PaceMATE — Project Rules (for the LLM agent)

## 1. Source of truth
- Requirements: `SPEC.md`. Architecture: `docs/ARCHITECTURE.md`. Decisions: `docs/DECISIONS.md`. Tests: `docs/TESTING.md`.
- Do not add features outside the MVP scope without approval. If documents conflict or a requirement is ambiguous, ask first.

## 2. Architecture
- PHP 8.1+, PostgreSQL, HTML, CSS, vanilla JavaScript (ES modules). No frameworks, no Composer.
- Layers: `Controllers` (HTTP) → `Services` (business rules) → `Repositories` (SQL, PDO). `Domain` holds pure rules (no DB). `Views` are PHP page shells; screens are drawn by `public/assets/js/`.
- No SQL outside `src/Repositories`. No business rules in controllers or views.
- Always parameterised queries. Escape every user text rendered as HTML (`esc()` in JS).

## 3. Security
- Never commit secrets (`config/config.local.php` is git-ignored). `password_hash` / `password_verify` only.
- Authorization is checked on the server for every request (`Controller::user($role)` + ownership checks in services).
- Sign-up may create a runner or an organizer; organizer sign-up must atomically create exactly one owned club and require its name.
- Critical integrity rules live in the database too (unique, check, foreign keys) and use transactions/row locks.

## 3b. Integration with TrailSense (Assignment 3)
- Read `docs/INTEGRATION.md` first. Only `src/Integrations/TrailSenseClient.php` calls TrailSense; rules live in `Services/TrailService.php`.
- A TrailSense failure must never break a PaceMate screen; the browser never calls TrailSense directly (CSP stays `'self'`).
- Partner API (`/partner/v1/...`): key required, no session, never personal data. Inside v1 only add fields; breaking change = v2.
- Tests never call the real TrailSense: use `tests/support/FakeTrailSense.php` or the stub in `tests/fixtures/trailsense-stub`;
  fixtures are answers recorded from the real API.

## 4. Workflow
1. Read the relevant code and SPEC. 2. Plan before editing. 3. Implement only the approved scope.
4. Run `./scripts/test.sh` and report the real result. Never claim a test passed without running it.
5. Check screens manually in the browser (mobile width) before accepting UI changes. 6. No commits without approval.

## 5. Database
- `db/schema.sql` = structure. `db/seed.sql` = demo data, local only. Never run the seed on production.
- Tests use their own database (`pacemate_test`) and refuse to run on any other name.

## 6. UI
- Mobile-first, one design system in `assets/css/app.css`. Every screen needs loading, empty, error and success states.
- Every metric shows its label and unit. Colour is never the only signal. Touch targets ≥ 44px. Check contrast and keyboard use.

## 7. Commands
`./scripts/setup.sh [--reset]` · `./scripts/serve.sh` · `./scripts/test.sh`
