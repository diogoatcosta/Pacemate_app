-- PaceMATE — demo data for LOCAL development and the live demo ONLY.
-- Run schema.sql first. Re-runnable: it empties the tables and restarts the ids.
-- Dates are relative to "now", so the demo always looks fresh.
-- NEVER run this against production data.
-- On FEUP's shared database, prepend `SET search_path TO "PaceMate";` in the same SQL batch.
--
-- Every demo account uses the password:  pacemate123
--   ana.runner@example.com      runner (has upcoming runs, history and progress)
--   sofia.organizer@example.com organizer of "Porto Running Community"
--   rui.organizer@example.com   organizer of "Matosinhos Runners"

BEGIN;

SET LOCAL TIME ZONE 'Europe/Lisbon';

TRUNCATE trail_reports, attendance, registrations, activities, clubs, runner_profiles, users RESTART IDENTITY CASCADE;

INSERT INTO users (name, email, password_hash, role) VALUES
    ('Ana Silva',      'ana.runner@example.com',      '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'runner'),
    ('Miguel Costa',   'miguel.runner@example.com',   '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'runner'),
    ('Sofia Martins',  'sofia.organizer@example.com', '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'organizer'),
    ('Rui Almeida',    'rui.organizer@example.com',   '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'organizer'),
    ('Beatriz Lopes',  'beatriz.runner@example.com',  '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'runner'),
    ('Carlos Pinto',   'carlos.runner@example.com',   '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'runner'),
    ('Diana Ferreira', 'diana.runner@example.com',    '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'runner'),
    ('Eduardo Reis',   'eduardo.runner@example.com',  '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'runner'),
    ('Filipa Sousa',   'filipa.runner@example.com',   '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'runner'),
    ('Gonçalo Matos',  'goncalo.runner@example.com',  '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'runner'),
    ('Helena Dias',    'helena.runner@example.com',   '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'runner'),
    ('Inês Rocha',     'ines.runner@example.com',     '$2y$10$E0TX1s.7mTeqDlSTB7VkIu/ltTTreE1vVHAxqgJtnSAdlGY1cW89m', 'runner');

INSERT INTO clubs (name, description, organizer_user_id)
SELECT v.name, v.description, u.id
FROM (VALUES
    ('Porto Running Community', 'Runs for every level around Porto: social jogs, long runs and tempo sessions.', 'sofia.organizer@example.com'),
    ('Matosinhos Runners',      'Sea-side runs between Matosinhos and Gaia. Coffee after every session.',        'rui.organizer@example.com')
) AS v (name, description, email)
JOIN users u ON u.email = v.email;

INSERT INTO runner_profiles (user_id, pace_sec_per_km, level, preferred_km)
SELECT id, 345, 'intermediate', 8 FROM users WHERE email = 'ana.runner@example.com';

-- ---------------------------------------------------------------------------
-- Activities. Columns: club, title, description, when, city, meeting point,
-- km, fastest pace (s/km), slowest pace (s/km), level, capacity, status.
-- ---------------------------------------------------------------------------
INSERT INTO activities (club_id, title, description, scheduled_at, city, location,
                        distance_km, pace_min_sec_per_km, pace_max_sec_per_km, level, capacity, status)
SELECT c.id, v.title, v.description, v.at, v.city, v.location, v.km, v.pmin, v.pmax, v.level, v.cap, v.status
FROM (VALUES
  -- upcoming
  ('Porto Running Community','Easy Run by the River','A relaxed social run along the Douro. Perfect if you are new to group running.',
     date_trunc('day', now()) + INTERVAL '2 days 18 hours 30 minutes','Porto','Cais da Ribeira, next to the fountain',5.0::NUMERIC,360,420,'beginner',15,'published'),
  ('Porto Running Community','Porto 10K Training','Steady 10K at a comfortable pace with a regroup every 3 km.',
     date_trunc('day', now()) + INTERVAL '4 days 19 hours','Porto','Parque da Cidade, main entrance',10.0,300,360,'intermediate',20,'published'),
  ('Porto Running Community','Advanced Tempo Session','Warm-up, 5 km at tempo pace and a cool-down. Bring a watch.',
     date_trunc('day', now()) + INTERVAL '6 days 7 hours','Porto','Foz do Douro, Pérgola',8.0,270,300,'advanced',10,'published'),
  ('Porto Running Community','Saturday Long Run','Build endurance with a long, steady loop. Water stop at km 7.',
     date_trunc('day', now()) + (CASE WHEN extract(dow FROM now()) = 6 THEN 7 ELSE 6 - extract(dow FROM now())::int END) * INTERVAL '1 day' + INTERVAL '9 hours',
     'Porto','Parque da Cidade, south gate',14.0,330,390,'intermediate',25,'published'),
  ('Porto Running Community','Sunrise 5K Sprint','Fast and short, only a few places. Get there early.',
     date_trunc('day', now()) + INTERVAL '1 day 7 hours 30 minutes','Gaia','Cais de Gaia, cable car station',5.0,300,330,'intermediate',4,'published'),
  ('Matosinhos Runners','Matosinhos Beach Intervals','Structured intervals on the promenade: 6 x 800 m.',
     date_trunc('day', now()) + INTERVAL '3 days 19 hours','Matosinhos','Praia de Matosinhos, lighthouse',8.0,300,330,'advanced',20,'published'),
  ('Matosinhos Runners','Beach Run (Cancelled)','Cancelled because of the weather. We will announce a new date soon.',
     date_trunc('day', now()) + INTERVAL '3 days 18 hours','Matosinhos','Praia de Matosinhos',6.0,345,405,'beginner',20,'cancelled'),
  ('Matosinhos Runners','Gaia Riverside Social','A friendly run along the river. Nobody is left behind.',
     date_trunc('day', now()) + INTERVAL '4 days 19 hours 30 minutes','Gaia','Cais de Gaia, in front of the cellars',6.0,390,435,'beginner',25,'published'),
  ('Matosinhos Runners','Sunday Lighthouse Run','Easy pace towards the Leça lighthouse. Coffee together afterwards.',
     date_trunc('day', now()) + (CASE WHEN extract(dow FROM now()) = 0 THEN 7 ELSE 7 - extract(dow FROM now())::int END) * INTERVAL '1 day' + INTERVAL '9 hours 30 minutes',
     'Matosinhos','Farol de Leça',6.0,360,420,'beginner',25,'published'),
  -- started yesterday: attendance not recorded yet (demo: organizer marks it)
  ('Porto Running Community','Friday Night 5K','Fast-ish 5K under the lights.',
     date_trunc('day', now()) - INTERVAL '1 day' + INTERVAL '19 hours','Porto','Jardins do Palácio de Cristal',5.0,300,345,'intermediate',20,'published'),
  -- past, with recorded attendance (history and progress)
  ('Porto Running Community','Sunday Community Run','Completed community run.',
     date_trunc('day', now()) - INTERVAL '7 days' + INTERVAL '10 hours','Porto','Jardins do Palácio de Cristal',6.0,330,390,'beginner',15,'published'),
  ('Matosinhos Runners','Matosinhos Morning Run','Completed morning run.',
     date_trunc('day', now()) - INTERVAL '15 days' + INTERVAL '8 hours','Matosinhos','Praia de Matosinhos',6.0,345,405,'beginner',20,'published'),
  ('Porto Running Community','Riverside Social Run','Completed social run.',
     date_trunc('day', now()) - INTERVAL '20 days' + INTERVAL '19 hours','Porto','Cais da Ribeira',7.0,360,420,'beginner',20,'published'),
  ('Porto Running Community','Parque Tempo Run','Completed tempo run.',
     date_trunc('day', now()) - INTERVAL '40 days' + INTERVAL '19 hours','Porto','Parque da Cidade',8.0,300,345,'intermediate',20,'published'),
  ('Porto Running Community','Foz Long Run','Completed long run.',
     date_trunc('day', now()) - INTERVAL '70 days' + INTERVAL '9 hours','Porto','Foz do Douro',14.0,330,390,'intermediate',25,'published'),
  ('Porto Running Community','Hill Repeats','Completed hill session.',
     date_trunc('day', now()) - INTERVAL '100 days' + INTERVAL '19 hours','Porto','Parque da Cidade',5.0,300,345,'advanced',15,'published'),
  ('Porto Running Community','Autumn Half Prep','Completed long preparation run.',
     date_trunc('day', now()) - INTERVAL '130 days' + INTERVAL '9 hours','Porto','Foz do Douro',16.0,330,390,'intermediate',25,'published')
) AS v (club, title, description, at, city, location, km, pmin, pmax, level, cap, status)
JOIN clubs c ON c.name = v.club;

-- ---------------------------------------------------------------------------
-- Assignment 3 — trail runs on TrailSense trails (trail_id = TrailSense id, trail_name = snapshot).
-- TrailSense ids: 1 Trilho do Rio Febros (Gaia), 2 Trilho dos Romanos (Valongo), 3 Trilho do Castelo (Valongo).
-- ---------------------------------------------------------------------------
INSERT INTO activities (club_id, title, description, scheduled_at, city, location,
                        distance_km, pace_min_sec_per_km, pace_max_sec_per_km, level, capacity, status, trail_id, trail_name)
SELECT c.id, v.title, v.description, v.at, v.city, v.location, v.km, v.pmin, v.pmax, v.level, v.cap, 'published', v.trail_id, v.trail_name
FROM (VALUES
  ('Porto Running Community','Trail Run: Serras do Porto (Castelo loop)','Our first trail run: the Castelo loop above the Ferreira river. Trail shoes recommended, we regroup at the top of every climb.',
     date_trunc('day', now()) + INTERVAL '2 days 9 hours','Valongo','Trilho do Castelo start, Valongo',5.8::NUMERIC,390,450,'intermediate',15,3,'Trilho do Castelo'),
  ('Porto Running Community','Roman Mines Hill Repeats','Short and steep: hill repeats on the Santa Justa ridge, past the old Roman gold mines.',
     date_trunc('day', now()) + INTERVAL '3 days 8 hours 30 minutes','Valongo','Trilho dos Romanos start, Valongo',4.1,360,420,'advanced',10,2,'Trilho dos Romanos'),
  ('Matosinhos Runners','Febros Riverside Trail','Gentle trail run along the Febros valley. Good first trail for road runners.',
     date_trunc('day', now()) + INTERVAL '5 days 9 hours 30 minutes','Gaia','Parque Biológico de Gaia, entrance',4.3,390,450,'beginner',20,1,'Trilho do Rio Febros'),
  -- yesterday: Ana took part and can now report the trail condition to TrailSense (demo)
  ('Porto Running Community','Sunday Trail Run: Castelo','Club trail run on the Castelo loop.',
     date_trunc('day', now()) - INTERVAL '1 day' + INTERVAL '9 hours','Valongo','Trilho do Castelo start, Valongo',5.8,390,450,'intermediate',15,3,'Trilho do Castelo')
) AS v (club, title, description, at, city, location, km, pmin, pmax, level, cap, trail_id, trail_name)
JOIN clubs c ON c.name = v.club;

-- ---------------------------------------------------------------------------
-- Registrations
-- ---------------------------------------------------------------------------
INSERT INTO registrations (activity_id, runner_user_id, status)
SELECT a.id, u.id, 'registered'
FROM (VALUES
  ('Easy Run by the River','ana.runner@example.com'),('Easy Run by the River','miguel.runner@example.com'),
  ('Easy Run by the River','beatriz.runner@example.com'),('Easy Run by the River','carlos.runner@example.com'),
  ('Porto 10K Training','ana.runner@example.com'),('Porto 10K Training','diana.runner@example.com'),('Porto 10K Training','eduardo.runner@example.com'),
  ('Advanced Tempo Session','filipa.runner@example.com'),('Advanced Tempo Session','goncalo.runner@example.com'),
  ('Saturday Long Run','miguel.runner@example.com'),('Saturday Long Run','helena.runner@example.com'),
  ('Sunrise 5K Sprint','miguel.runner@example.com'),('Sunrise 5K Sprint','beatriz.runner@example.com'),
  ('Sunrise 5K Sprint','carlos.runner@example.com'),('Sunrise 5K Sprint','diana.runner@example.com'),
  ('Matosinhos Beach Intervals','filipa.runner@example.com'),('Matosinhos Beach Intervals','goncalo.runner@example.com'),
  ('Beach Run (Cancelled)','ana.runner@example.com'),
  ('Gaia Riverside Social','ana.runner@example.com'),('Gaia Riverside Social','ines.runner@example.com'),
  ('Sunday Lighthouse Run','ines.runner@example.com'),('Sunday Lighthouse Run','helena.runner@example.com'),
  ('Friday Night 5K','ana.runner@example.com'),('Friday Night 5K','miguel.runner@example.com'),
  ('Friday Night 5K','beatriz.runner@example.com'),('Friday Night 5K','carlos.runner@example.com'),
  ('Sunday Community Run','ana.runner@example.com'),('Sunday Community Run','miguel.runner@example.com'),('Sunday Community Run','beatriz.runner@example.com'),
  ('Matosinhos Morning Run','ana.runner@example.com'),('Matosinhos Morning Run','ines.runner@example.com'),
  ('Riverside Social Run','ana.runner@example.com'),('Riverside Social Run','carlos.runner@example.com'),
  ('Parque Tempo Run','ana.runner@example.com'),
  ('Foz Long Run','ana.runner@example.com'),('Foz Long Run','diana.runner@example.com'),
  ('Hill Repeats','ana.runner@example.com'),
  ('Autumn Half Prep','ana.runner@example.com'),
  ('Trail Run: Serras do Porto (Castelo loop)','miguel.runner@example.com'),('Trail Run: Serras do Porto (Castelo loop)','diana.runner@example.com'),
  ('Trail Run: Serras do Porto (Castelo loop)','eduardo.runner@example.com'),('Trail Run: Serras do Porto (Castelo loop)','filipa.runner@example.com'),
  ('Roman Mines Hill Repeats','goncalo.runner@example.com'),('Roman Mines Hill Repeats','filipa.runner@example.com'),
  ('Febros Riverside Trail','ines.runner@example.com'),
  ('Sunday Trail Run: Castelo','ana.runner@example.com'),('Sunday Trail Run: Castelo','miguel.runner@example.com'),
  ('Sunday Trail Run: Castelo','helena.runner@example.com')
) AS v (title, email)
JOIN activities a ON a.title = v.title
JOIN users u ON u.email = v.email;

-- One cancelled registration (Carlos left the Easy Run): history is kept, the place is free again.
UPDATE registrations SET status = 'cancelled', cancelled_at = CURRENT_TIMESTAMP - INTERVAL '1 day'
WHERE runner_user_id = (SELECT id FROM users WHERE email = 'carlos.runner@example.com')
  AND activity_id    = (SELECT id FROM activities WHERE title = 'Easy Run by the River');

-- ---------------------------------------------------------------------------
-- Attendance for past activities. Ana misses "Hill Repeats", Beatriz misses "Sunday Community Run".
-- "Friday Night 5K" has no attendance yet on purpose.
-- ---------------------------------------------------------------------------
INSERT INTO attendance (registration_id, attended, recorded_by_user_id)
SELECT r.id, v.attended, c.organizer_user_id
FROM (VALUES
  ('Sunday Community Run','ana.runner@example.com',TRUE),('Sunday Community Run','miguel.runner@example.com',TRUE),
  ('Sunday Community Run','beatriz.runner@example.com',FALSE),
  ('Matosinhos Morning Run','ana.runner@example.com',TRUE),('Matosinhos Morning Run','ines.runner@example.com',TRUE),
  ('Riverside Social Run','ana.runner@example.com',TRUE),('Riverside Social Run','carlos.runner@example.com',TRUE),
  ('Parque Tempo Run','ana.runner@example.com',TRUE),
  ('Foz Long Run','ana.runner@example.com',TRUE),('Foz Long Run','diana.runner@example.com',TRUE),
  ('Hill Repeats','ana.runner@example.com',FALSE),
  ('Autumn Half Prep','ana.runner@example.com',TRUE),
  ('Sunday Trail Run: Castelo','ana.runner@example.com',TRUE),('Sunday Trail Run: Castelo','miguel.runner@example.com',TRUE),
  ('Sunday Trail Run: Castelo','helena.runner@example.com',TRUE)
) AS v (title, email, attended)
JOIN activities a ON a.title = v.title
JOIN clubs c ON c.id = a.club_id
JOIN users u ON u.email = v.email
JOIN registrations r ON r.activity_id = a.id AND r.runner_user_id = u.id AND r.status = 'registered';

COMMIT;
