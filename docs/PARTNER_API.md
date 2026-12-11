# PaceMate Partner API v1 (Assignment 3)

For partner systems (today: TrailSense). Server to server; not for browsers. Design and both directions: [INTEGRATION.md](INTEGRATION.md).

- Base: `https://<pacemate>/api.php?route=` (works on Apache without URL rewriting).
- Auth: `Authorization: Bearer <key>` (or `X-API-Key: <key>`). One key per partner, set in `PARTNER_KEY_TRAILSENSE` (≥ 16 characters).
- No session cookie is created. JSON in UTF-8. Errors: `{"error": {"status": 4xx, "message": "..."}}`.
- Versioning: `v1` in the path; inside v1 only new fields/endpoints are added. A breaking change would be `/partner/v2/...` next to v1.
- Privacy: only public facts about runs. Never participant names, e-mails or attendance.

## GET /partner/v1/trail-runs
Upcoming, published runs that are on a TrailSense trail, earliest first.

| Query | Type | Default | Notes |
|---|---|---|---|
| `trail_id` | integer ≥ 1 | (all trails) | TrailSense trail id |
| `limit` | 1–50 | 10 | |

```bash
curl -H "Authorization: Bearer $KEY" "https://<pacemate>/api.php?route=/partner/v1/trail-runs&trail_id=3"
```
```json
{"api_version": "1", "partner": "trailsense", "count": 1, "data": [{
  "id": 20, "title": "Trail Run: Serras do Porto (Castelo loop)", "club": {"name": "Porto Running Community"},
  "starts_at": "2026-12-13T09:00:00+00:00", "city": "Valongo", "meeting_point": "Trilho do Castelo start, Valongo",
  "distance_km": 5.8, "pace": {"min_sec_per_km": 390, "max_sec_per_km": 450, "label": "6:30–7:30"}, "level": "intermediate",
  "capacity": 15, "spots_left": 11, "trail": {"id": 3, "name": "Trilho do Castelo"},
  "link": "https://<pacemate>/index.php?run=20"}]}
```

| Status | When |
|---|---|
| 200 | OK (also when the list is empty) |
| 400 | `trail_id` not a positive integer, `limit` outside 1–50 |
| 401 | no key |
| 403 | unknown key |
| 404 | unknown endpoint |
| 405 | method other than GET |
| 500 | internal error (details only in the server log) |

## OpenAPI (excerpt)
```yaml
openapi: 3.0.3
info: {title: PaceMate Partner API, version: "1.0"}
servers: [{url: "https://<pacemate>/api.php?route="}]
components:
  securitySchemes:
    bearer: {type: http, scheme: bearer}
    header: {type: apiKey, in: header, name: X-API-Key}
paths:
  /partner/v1/trail-runs:
    get:
      security: [{bearer: []}, {header: []}]
      parameters:
        - {name: trail_id, in: query, schema: {type: integer, minimum: 1}}
        - {name: limit, in: query, schema: {type: integer, minimum: 1, maximum: 50, default: 10}}
      responses:
        "200": {description: Trail runs}
        "400": {description: Bad parameter}
        "401": {description: Missing key}
        "403": {description: Invalid key}
```
