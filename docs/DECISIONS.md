# Technical Decisions — PaceMATE

## ADR-001 Technology stack — Accepted
PHP + PostgreSQL + HTML/CSS/vanilla JS on Apache (FEUP). No Composer or frameworks, so it deploys by copying files. Credentials live outside Git.

## ADR-002 Layered architecture — Accepted
Controllers → Services → Repositories, with a `Domain` folder for pure rules. (Original plan listed "Models"; the MVP passes plain arrays between layers and keeps rules in `Domain`, which is simpler and easier to test.)

## ADR-003 Single-page frontend on a JSON API — Accepted
Phone-first screens, no page reloads, and the same API can be reused by the next assignments (the app must be reachable by other applications). The API uses `api.php?route=/...` so it works on any Apache without rewrite rules.

## ADR-004 Registration safety — Accepted
Capacity is protected by a row lock (`SELECT ... FOR UPDATE`) inside a transaction, plus a partial unique index for one active registration per runner. Verified with 10 simultaneous requests for 3 places.

## ADR-005 Cancelled registrations stay as history — Accepted
Cancelling updates the row (`status`, `cancelled_at`) instead of deleting it. A runner can join again later (new row).

## ADR-006 Pace fit is rule-based — Accepted
A 0–100 score from the runner's saved preferences (table `runner_profiles`). Not AI; documented as US12.

## ADR-007 Data-first run cards and an original route mark — Accepted
Run cards remain data-first and may use a small original abstract route ribbon as visual texture; it never represents a real geographic route. The sign-in screen uses an inline SVG route mark; no images are loaded from the network.

## ADR-008 System font stack and strict CSP — Accepted
No external fonts or scripts: works offline for the live demo, and the Content-Security-Policy only allows our own files.

## ADR-009 Organizer self-service sign-up — Accepted
Sign-up may create an organizer when a club name is supplied. The organizer and their single owned club are created in one transaction; server-side ownership checks restrict management to that club. The seed remains the source of demo accounts.

## ADR-010 Full participant names on authenticated run details — Accepted
Any authenticated user who can view a run may see the full names of active participants. Organizer-only attendance controls and ownership checks remain unchanged.

## ADR-011 Integration with TrailSense through server-to-server REST calls — Accepted (Assignment 3)
PaceMate's server calls TrailSense; the browser only talks to PaceMate. Keeps the strict CSP (`connect-src 'self'`), keeps the key secret,
and lets PaceMate decide what a TrailSense failure means. All calls go through `Integrations/TrailSenseClient` (short timeouts, cache, no exceptions).

## ADR-012 Store the TrailSense trail id plus a name snapshot — Accepted (Assignment 3)
No foreign key across systems. The id is checked with TrailSense when set or changed; the name is copied so lists work when TrailSense is
down. Alternative (ask TrailSense for the name on every list) rejected: Discover would depend on another system.

## ADR-013 Trail reports: save first, then send, idempotent id — Accepted (Assignment 3)
`trail_reports` keeps each report (`pending` → `sent`). `external_id = pm-a<activity>-u<user>` is stable, so a retry after a timeout
cannot create a duplicate on TrailSense. Only first name + initial + club are sent. No background job: the user taps "Send again".

## ADR-014 Partner API with one key per partner, same error shape as TrailSense — Accepted (Assignment 3)
`/partner/v1/trail-runs` for TrailSense: key in `Authorization: Bearer` or `X-API-Key` (`PARTNER_KEY_TRAILSENSE`), `hash_equals`, no
session started, only public facts about runs. Errors as `{"error":{"status","message"}}`, like TrailSense, so both clients parse errors
the same way. Versioned in the path; inside v1 only additive changes.
