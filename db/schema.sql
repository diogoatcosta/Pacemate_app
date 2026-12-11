-- PaceMATE — PostgreSQL schema (MVP)
-- Structure only: no credentials and no data. Demo data lives in seed.sql.
-- Safe to run once on an empty database. Use scripts/setup.sh --reset to rebuild locally.
-- On FEUP's shared database, prepend `SET search_path TO "PaceMate";` in the same SQL batch.
-- Never run this against the shared `public` schema: the DROP below removes matching tables.
DROP TABLE IF EXISTS
    trail_reports,
    attendance,
    registrations,
    activities,
    runner_profiles,
    clubs,
    users
CASCADE;
CREATE TABLE users (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name          VARCHAR(100) NOT NULL CHECK (length(trim(name)) > 0),
    email         VARCHAR(255) NOT NULL,
    password_hash TEXT         NOT NULL,
    role          VARCHAR(20)  NOT NULL DEFAULT 'runner'
                  CHECK (role IN ('runner', 'organizer')),
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT CURRENT_TIMESTAMP
);
-- Emails are case-insensitive: Ana@x.com and ana@x.com are the same account.
CREATE UNIQUE INDEX uq_users_email ON users (lower(email));

CREATE TABLE clubs (
    id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name              VARCHAR(120) NOT NULL,
    description       TEXT,
    organizer_user_id BIGINT       NOT NULL UNIQUE   -- MVP: one club per organizer
                      REFERENCES users (id) ON DELETE RESTRICT,
    created_at        TIMESTAMPTZ  NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE activities (
    id                  BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    club_id             BIGINT        NOT NULL REFERENCES clubs (id) ON DELETE RESTRICT,
    title               VARCHAR(150)  NOT NULL CHECK (length(trim(title)) > 0),
    description         TEXT,
    scheduled_at        TIMESTAMPTZ   NOT NULL,
    city                VARCHAR(60)   NOT NULL,            -- used by the Location filter
    location            VARCHAR(255)  NOT NULL,            -- meeting point inside the city
    distance_km         NUMERIC(5, 2) NOT NULL CHECK (distance_km > 0 AND distance_km <= 100),
    pace_min_sec_per_km INTEGER       NOT NULL CHECK (pace_min_sec_per_km BETWEEN 120 AND 900), -- fastest
    pace_max_sec_per_km INTEGER       NOT NULL CHECK (pace_max_sec_per_km BETWEEN 120 AND 900), -- slowest
    level               VARCHAR(20)   NOT NULL
                        CHECK (level IN ('beginner', 'intermediate', 'advanced')),
    capacity            INTEGER       NOT NULL CHECK (capacity > 0 AND capacity <= 1000),
    status              VARCHAR(20)   NOT NULL DEFAULT 'published'
                        CHECK (status IN ('draft', 'published', 'cancelled')),
    created_at          TIMESTAMPTZ   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMPTZ   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Assignment 3 (integration with TrailSense): optional TrailSense trail of a trail run.
    -- trail_id is TrailSense's id (another system: no foreign key possible); trail_name is a snapshot taken
    -- when the organizer picked the trail, so lists still work when TrailSense is down.
    trail_id            INTEGER       CHECK (trail_id > 0),
    trail_name          VARCHAR(150),
    CONSTRAINT ck_pace_order CHECK (pace_max_sec_per_km >= pace_min_sec_per_km),
    CONSTRAINT ck_trail_pair CHECK ((trail_id IS NULL) = (trail_name IS NULL))
);

CREATE TABLE registrations (
    id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    activity_id    BIGINT      NOT NULL REFERENCES activities (id) ON DELETE RESTRICT,
    runner_user_id BIGINT      NOT NULL REFERENCES users (id)      ON DELETE RESTRICT,
    status         VARCHAR(20) NOT NULL DEFAULT 'registered'
                   CHECK (status IN ('registered', 'cancelled')),
    registered_at  TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_at   TIMESTAMPTZ,
    CONSTRAINT ck_cancelled_at CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))
);
-- One ACTIVE registration per runner and activity. Cancelled rows stay for history,
-- so a runner can cancel and join again.
CREATE UNIQUE INDEX uq_active_registration
    ON registrations (activity_id, runner_user_id) WHERE status = 'registered';

CREATE TABLE attendance (
    id                  BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    registration_id     BIGINT      NOT NULL UNIQUE      -- one attendance record per registration
                        REFERENCES registrations (id) ON DELETE RESTRICT,
    attended            BOOLEAN     NOT NULL,
    recorded_by_user_id BIGINT      NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    recorded_at         TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Assignment 3: trail condition reports a runner (or the organizer) sends to TrailSense after a trail run.
-- Kept here too, so the runner sees what was sent and a report that could not be delivered can be retried.
-- external_id is stable (pm-a<activity>-u<user>): TrailSense uses it to ignore duplicates (idempotency).
CREATE TABLE trail_reports (
    id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    activity_id      BIGINT       NOT NULL REFERENCES activities (id) ON DELETE RESTRICT,
    user_id          BIGINT       NOT NULL REFERENCES users (id)      ON DELETE RESTRICT,
    trail_id         INTEGER      NOT NULL CHECK (trail_id > 0),
    condition        VARCHAR(10)  NOT NULL CHECK (condition IN ('good', 'muddy', 'obstacle', 'overgrown', 'closed')),
    note             VARCHAR(300) NOT NULL DEFAULT '',
    external_id      VARCHAR(80)  NOT NULL UNIQUE,
    status           VARCHAR(10)  NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'sent')),
    remote_id        INTEGER,                                   -- id of the report in TrailSense once sent
    created_at       TIMESTAMPTZ  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at          TIMESTAMPTZ,
    CONSTRAINT uq_trail_report_once UNIQUE (activity_id, user_id),  -- one report per person per run
    CONSTRAINT ck_report_sent CHECK ((status = 'sent') = (sent_at IS NOT NULL))
);

-- Optional runner preferences used by the "Pace fit" indicator.
CREATE TABLE runner_profiles (
    user_id          BIGINT PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
    pace_sec_per_km  INTEGER      NOT NULL CHECK (pace_sec_per_km BETWEEN 120 AND 900),
    level            VARCHAR(20)  NOT NULL CHECK (level IN ('beginner', 'intermediate', 'advanced')),
    preferred_km     NUMERIC(4,1) NOT NULL CHECK (preferred_km > 0 AND preferred_km <= 100),
    updated_at       TIMESTAMPTZ  NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Indexes for browsing, dashboards and the organizer views.
CREATE INDEX idx_activities_status_date ON activities (status, scheduled_at);
CREATE INDEX idx_activities_city        ON activities (city);
CREATE INDEX idx_activities_club        ON activities (club_id, scheduled_at);
CREATE INDEX idx_registrations_runner   ON registrations (runner_user_id, status);
CREATE INDEX idx_registrations_activity ON registrations (activity_id, status);
CREATE INDEX idx_activities_trail       ON activities (trail_id, scheduled_at) WHERE trail_id IS NOT NULL;


COMMIT;