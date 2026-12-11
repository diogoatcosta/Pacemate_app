-- Assignment 3 — integration with TrailSense. Upgrades an EXISTING PaceMate database (e.g. FEUP) without losing data.
-- A fresh install does not need this: db/schema.sql already has these columns and tables.
-- On FEUP's shared database, run it as:  SET search_path TO "PaceMate";  followed by this file, in the same batch.
BEGIN;
ALTER TABLE activities ADD COLUMN IF NOT EXISTS trail_id   INTEGER CHECK (trail_id > 0);
ALTER TABLE activities ADD COLUMN IF NOT EXISTS trail_name VARCHAR(150);
DO $$ BEGIN
    ALTER TABLE activities ADD CONSTRAINT ck_trail_pair CHECK ((trail_id IS NULL) = (trail_name IS NULL));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
CREATE INDEX IF NOT EXISTS idx_activities_trail ON activities (trail_id, scheduled_at) WHERE trail_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS trail_reports (
    id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    activity_id      BIGINT       NOT NULL REFERENCES activities (id) ON DELETE RESTRICT,
    user_id          BIGINT       NOT NULL REFERENCES users (id)      ON DELETE RESTRICT,
    trail_id         INTEGER      NOT NULL CHECK (trail_id > 0),
    condition        VARCHAR(10)  NOT NULL CHECK (condition IN ('good', 'muddy', 'obstacle', 'overgrown', 'closed')),
    note             VARCHAR(300) NOT NULL DEFAULT '',
    external_id      VARCHAR(80)  NOT NULL UNIQUE,
    status           VARCHAR(10)  NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'sent')),
    remote_id        INTEGER,
    created_at       TIMESTAMPTZ  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at          TIMESTAMPTZ,
    CONSTRAINT uq_trail_report_once UNIQUE (activity_id, user_id),
    CONSTRAINT ck_report_sent CHECK ((status = 'sent') = (sent_at IS NOT NULL))
);
COMMIT;
