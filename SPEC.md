
# PaceMATE — MVP Specification

## 1. Product Overview

PaceMATE is a web application that connects runners and running clubs in one place.

It reduces the friction involved in discovering running activities, understanding their details, registering for a run and managing participation.

For organizers, it centralizes activity creation, registration management, participant information and attendance tracking.

## 2. Problem Statement

Running activities are often announced through fragmented channels such as social media, messaging groups and separate registration forms.

Runners may struggle to find relevant activities and understand their distance, pace, level, date and meeting point. Organizers must often manage registrations and attendance manually.

PaceMATE provides one centralized experience for discovering, joining and managing running activities.

## 3. MVP Goals

The MVP must:

1. Allow users to access the application according to their role.
2. Display available running activities.
3. Allow runners to search and filter activities.
4. Provide detailed activity information.
5. Support registration and cancellation with capacity validation.
6. Display a runner's upcoming and past activities.
7. Provide a basic participation summary.
8. Allow organizers to create and manage activities.
9. Display registered participants and record attendance.
10. Persist application data in PostgreSQL.
11. Provide a usable, responsive interface, including on mobile screens.
12. Include automated tests and manual verification.

## 4. User Roles

### Runner

Can discover activities, view their details, register for activities, cancel registrations and review their participation history.

### Organizer

Can create and manage activities, view registrations and participants, and record attendance.

Access to organizer functionality must be restricted to authorized organizers.

## 5. Functional Requirements

### US01 — Browse Activities

The system must display published activities that runners can discover.

Each activity card should show its title, date and time, meeting location, distance, pace, level and available/capacity information.

Acceptance criteria:
- Activities are loaded from PostgreSQL.
- Only published, non-cancelled activities are displayed as available.
- An informative empty state is shown when no activities are available.
- Activity details can be opened from the list.

### US02 — Filter Activities

Runners can filter activities using the criteria established in Assignment 1:
- Location
- Distance
- Pace
- Level
- Date

Acceptance criteria:
- Filters affect the activities displayed.
- Multiple compatible filters can be combined.
- Clearing filters restores the unfiltered results.
- Invalid filter values are handled safely.

### US03 — View Activity Details

Runners can view the complete information for an activity.

The details include title, date, time, meeting point, distance, pace, level, organizer and registration/capacity information.

Acceptance criteria:
- The information comes from the database.
- Invalid or unavailable activity identifiers produce a clear error or not-found page.
- The interface communicates whether registration is possible.

### US04 — Register for or Cancel an Activity

Runners can register for an activity and cancel their own registration.

Acceptance criteria:
- Registration is permitted only when registration is open.
- The activity must have available places.
- A runner cannot register more than once for the same activity.
- Successful registration is saved in PostgreSQL.
- The available-place count is updated correctly.
- The activity appears in the runner's upcoming activities.
- Cancellation updates the registration and makes the place available again.
- Invalid requests produce a clear message.
- Concurrent registration attempts must not cause the activity to exceed capacity.

### US05 — View Upcoming and Past Activities

Runners can view activities for which they have registered, separated into upcoming and past activities.

Acceptance criteria:
- The list is specific to the authenticated runner.
- Upcoming and past activities are displayed in the correct sections based on their scheduled date and time.
- Cancelled registrations are not presented as active upcoming registrations.
- An empty state is shown when a section contains no activities.

### US06 — Track Basic Running Progress

Runners can review basic participation information.

For the MVP, the summary is limited to:
- Number of activities joined.
- Number of attended activities.
- Total distance from attended activities during the current calendar month.
- A basic history of past activities.

Distance must be derived from saved activity and attendance data, not invented or manually incremented without a corresponding record.

Advanced personal records and external running-tracker integrations are out of scope.

### US07 — Create an Activity

Authorized organizers can create and publish a running activity.

Required fields:
- Title
- Date and time
- Meeting location
- Distance
- Pace information
- Level
- Capacity

Acceptance criteria:
- Required fields are validated on the server.
- Distance and capacity must be positive.
- The activity date and time must be valid.
- Capacity must be a positive integer.
- The activity is associated with its organizer/club.
- Successfully published activities are saved to PostgreSQL and become discoverable.
- Invalid submissions do not create incomplete activities.

### US08 — Manage Registrations and Capacity

Organizers can review registration information for their activities.

Acceptance criteria:
- The system displays the number of registered runners and the activity capacity.
- Available places are calculated from valid registrations.
- Registration and cancellation changes are reflected in the organizer's view.
- Capacity cannot be reduced below the number of existing active registrations.
- Organizers cannot manage activities they are not authorized to manage.

### US09 — Manage Participants

Organizers can view the participants registered for their activities.

Acceptance criteria:
- The participant list is loaded from PostgreSQL.
- The list identifies registered runners.
- The organizer can distinguish registered participants from recorded attendance.
- Only authorized organizers can access the relevant participant information.

### US10 — Record Attendance

Organizers can record whether registered participants attended an activity.

Acceptance criteria:
- Attendance can only be recorded for a registered participant.
- Attendance changes are persisted in PostgreSQL.
- Attendance is associated with the relevant activity and runner.
- Repeated submissions do not create duplicate attendance records.
- Attendance information is available for the runner's participation summary.

### US11 — Edit or Cancel an Activity

Organizers can edit or cancel activities they are authorized to manage.

Acceptance criteria:
- Only the activity's authorized organizer can modify it.
- Edited information is validated and saved.
- Cancelled activities are no longer available for new registrations.
- Cancellation is clearly communicated to users.
- Existing registrations and attendance history are handled consistently.
- An activity cannot be edited or cancelled by an unrelated user.

### US12 — Pace fit (small enhancement of US01/US02)

Each run shows a 0–100 "Pace fit" for the logged-in runner: 50 points for pace, 30 for level, 20 for distance, based on preferences saved in Profile. Runners can sort by "Best fit". It is plain arithmetic (`Domain/MatchScore.php`), **not** AI, so the Out of Scope item "AI-powered recommendations" still holds.

## 5b. Assignment 3 — integration with TrailSense

Full design, APIs, tests and configuration: `docs/INTEGRATION.md`. PaceMate and TrailSense (hiking trails + weather risk check) stay two
products and talk through REST APIs (server to server, keys per direction).

### US13 — Run on a TrailSense trail (organizer)
So that runners know exactly where a trail run goes, an organizer can attach a TrailSense trail to a run.
- The form has an optional trail search (TrailSense `GET /api/v1/trails?q=`); choosing a trail fills the distance (if empty) and the city.
- The server checks the trail with TrailSense (`GET /trails/{id}`) and stores its id and name; the name sent by the browser is ignored.
- A trail that does not exist → 422 on `trailId`; TrailSense not answering → 503 and nothing is saved; runs without a trail never call TrailSense.
- Editing a run without changing its trail works even when TrailSense is down. Trail runs show "Trail run · <trail>" on cards and details.

### US14 — Trail conditions before the run (everyone)
So that runners can decide to go and pack well, the details of an upcoming trail run show TrailSense's risk verdict for the run window.
- Window: start time → + distance × slowest pace × 1.15, rounded up to 5 min, kept in 30–720 min.
- Shows the verdict as words and colour, its reason, the time window, sunset and up to 3 factors that need care with their precaution.
- TrailSense down / trail removed → a clear message; the rest of the details still work. Not shown for past or cancelled runs.

### US15 — Tell hikers how the trail was (participants, organizer)
So that hikers on TrailSense get fresh trail conditions, a participant (still registered) or the organizer can send one trail report
per run, from the start of the run until 7 days later.
- Conditions: good, muddy, obstacle, overgrown, closed; note ≤ 300 characters.
- Saved in PaceMate first, then sent with `POST /trails/{id}/reports` (key). Only first name + initial + club leave PaceMate.
- TrailSense down → report kept as pending with "Send again"; the retry uses the same `external_id`, so TrailSense never stores it twice.

### US16 — Partner API for TrailSense
So that TrailSense can show club runs on its trail pages, PaceMate offers `GET api.php?route=/partner/v1/trail-runs[&trail_id=][&limit=]`.
- Key required (401 without, 403 wrong); no session cookie; upcoming published trail runs only; no participant names or e-mails.
- Each run has a `link` that opens it in PaceMate (`index.php?run=ID`, kept through the login page).

## 6. Authentication and Authorization

The MVP needs a basic way to identify runners and organizers.

- Users can register and log in.
- Passwords are securely hashed.
- Authenticated users have a role. Public sign-up supports runners and organizers; organizer sign-up requires a club name and creates the organizer and club atomically.
- Runner and organizer actions are protected by server-side authorization.
- Users cannot access another runner's private participation information.
- Organizers cannot modify activities belonging to unrelated organizers.
- Sessions are handled securely.
- Invalid credentials produce a generic error message.

**Decision:** users may choose runner or organizer during public sign-up. Organizer sign-up requires a club name and creates the account and its single owned club in one transaction. Each organizer can manage only activities belonging to their club; all ownership checks remain server-side. The seed continues to provide demo accounts.

## 7. Out of Scope

The following Assignment 1 future features are excluded from the MVP:

- AI-powered recommendations.
- Achievements and challenges.
- Club verification workflows.
- External tracker integrations, including Strava.
- Paid activities and payment processing.

Also excluded unless time permits after the core requirements work:
- Advanced personal records and analytics.
- Push notifications and messaging.
- Complex administrative dashboards.
- Advanced social networking features.

## 8. Data Model

The initial database design is expected to contain the following tables.

### users

- id: primary key.
- name: user's display name.
- email: unique email address.
- password_hash: securely hashed password.
- role: runner or organizer.
- created_at: account creation timestamp.

### clubs

- id: primary key.
- name: club name.
- description: optional description.
- organizer_user_id: foreign key to users.id.
- created_at: creation timestamp.

### activities

- id: primary key.
- club_id: foreign key to clubs.id.
- title: activity title.
- description: optional description.
- scheduled_at: activity date and time.
- city: Porto, Gaia or Matosinhos (used by the Location filter).
- location: meeting point inside the city.
- distance_km: distance in kilometres.
- pace_min_sec_per_km / pace_max_sec_per_km: the pace range of the run, in seconds per km (fastest and slowest).
- level: activity difficulty/experience level.
- capacity: maximum number of active registrations.
- status: draft, published or cancelled.
- created_at: creation timestamp.
- updated_at: last modification timestamp.

### registrations

- id: primary key.
- activity_id: foreign key to activities.id.
- runner_user_id: foreign key to users.id.
- status: registered or cancelled.
- registered_at: registration timestamp.
- cancelled_at: nullable cancellation timestamp.

A database constraint or equivalent transaction-safe mechanism must prevent duplicate active registrations for the same runner and activity.

### attendance

- id: primary key.
- registration_id: foreign key to registrations.id.
- attended: boolean attendance result.
- recorded_by_user_id: foreign key to users.id.
- recorded_at: timestamp.

The attendance design must enforce one attendance record per registration.

### runner_profiles (added during implementation)

- user_id: primary key and foreign key to users.id.
- pace_sec_per_km, level, preferred_km: the runner's preferences, used only by the Pace fit indicator (US12).
- updated_at: timestamp.

Foreign keys, uniqueness constraints, not-null constraints and appropriate indexes must be defined in the database schema.

The final schema must be reviewed before implementation.

## 9. Main User Flows

### Runner flow

1. Open Discover.
2. Browse and filter available activities.
3. Open an activity's details.
4. Register for the activity.
5. See confirmation and updated capacity.
6. Open My Running.
7. Review upcoming and past activities.
8. Review the basic participation summary.

### Organizer flow

1. Log in as an authorized organizer.
2. Open the organizer area.
3. Create and publish an activity.
4. Verify that the activity appears in Discover.
5. Open the activity's management view.
6. Review registered participants.
7. Record attendance.
8. Verify the updated attendance information.
9. Edit or cancel the activity when required.

## 10. Non-Functional Requirements

### Usability
- Mobile-first responsive layout.
- Consistent navigation, typography, spacing and visual hierarchy.
- Clear loading, success, error and empty states.
- Accessible labels, keyboard navigation and sufficient contrast.

### Security
- Parameterized SQL queries.
- Server-side validation.
- Secure password hashing.
- Authentication and authorization checks.
- Output escaping to mitigate cross-site scripting.
- No secrets committed to Git.
- Errors must not reveal database credentials or internal stack traces.

### Reliability
- Database constraints enforce critical data integrity rules.
- Transactions protect operations that update related records.
- Failed submissions must not leave partial or inconsistent data.

### Maintainability
- Follow the documented layered architecture.
- Keep files focused and responsibilities explicit.
- Avoid unnecessary dependencies.
- Maintain automated tests and traceability between requirements and tests.

### Deployment
- Target Apache, PHP and PostgreSQL on FEUP hosting.
- The deployed application must be accessible using a public URL.
- Production configuration must be separate from local development configuration.

## 11. Testing Strategy

Automated tests must cover the main business rules and critical flows.

Priority tests:
- Activity filtering.
- Registration with available capacity.
- Rejection of registration when capacity is full.
- Prevention of duplicate registrations.
- Registration cancellation and capacity updates.
- Validation of activity creation.
- Organizer authorization.
- Attendance recording and duplicate prevention.
- Upcoming/past activity classification.
- Basic monthly distance calculation.

Integration tests should verify persistence against a test database. Critical user flows must also be checked manually in the browser.

Tests must use a controlled test environment and must not modify production data.

## 12. Requirement Traceability

| Requirement | Main module | Automated verification |
|---|---|---|
| US01 | ActivityController, ActivityService, ActivityRepository | tests/Integration/ActivityFilterTest.php |
| US02 | ActivityService, ActivityRepository, Domain/DateRange | ActivityFilterTest, tests/Unit/DateRangeTest.php |
| US03 | ActivityController, ActivityService | ActivityFilterTest (details, drafts, privacy) |
| US04 | RegistrationService, RegistrationRepository, RegistrationRules | RegistrationTest, RegistrationRulesTest, Http/ApiTest (10 simultaneous requests) |
| US05 | RunnerController, ProgressService | tests/Integration/ProgressTest.php |
| US06 | ProgressService | ProgressTest (summary, monthly km) |
| US07 | ActivityService, ActivityValidator | ActivityManagementTest, ActivityValidatorTest |
| US08 | ActivityService (clubOverview) | ActivityManagementTest |
| US09 | OrganizerController, AttendanceService | AttendanceTest, Http/ApiTest |
| US10 | AttendanceService, AttendanceRepository | AttendanceTest, SchemaTest |
| US11 | ActivityService | ActivityManagementTest, Http/ApiTest |
| US12 | Domain/MatchScore, ProfileService | MatchScoreTest, AuthTest (profile) |
| Auth | AuthService, AuthController, Session | AuthTest, Http/ApiTest |

Frontend: `tests/js/` (formatting, XSS escaping, screen rendering) and `tests/e2e/smoke.py` (real browser, optional).

## 12b. Decisions taken during implementation

- **Registration open** = status `published` and the run has not started. There is no separate switch.
- **Joined** (US06) = active registrations in non-cancelled runs, past and upcoming.
- **Attendance rate** = attended / (attended + missed). Runs not yet checked do not count against the runner.
- **Km this month** counts only runs with attendance = present, in the current calendar month.
- **Attendance** can be recorded for any registered runner of a non-cancelled run; unchecked runs show "Awaiting check-in".
- **Cancelled runs** disappear from Discover, stay visible (marked Cancelled) in the runner's upcoming list, and keep their registrations as history.
- **Filters:** Distance short ≤5 km, mid >5–10, long >10. Pace is judged by the middle of the run's range: fast <5:30, steady 5:30–6:30, easy >6:30 per km. Date: today, next 7 days, next weekend. Unknown filter values are ignored.
- **Privacy:** authenticated users viewing an activity may see the full names of active participants. Organizers retain access to participant details and attendance management for their own club.

## 13. Definition of Done

A feature is complete only when:

1. It satisfies its acceptance criteria.
2. Data is persisted and retrieved correctly where applicable.
3. Relevant automated tests pass.
4. Input validation and error handling are implemented.
5. Authorization is verified where required.
6. The interface has been checked manually.
7. The implementation respects the architecture and project rules.
8. The change has been reviewed and its verification evidence is available.
