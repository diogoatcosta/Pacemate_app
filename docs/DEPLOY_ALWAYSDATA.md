# Deploy PaceMate on alwaysdata (Assignment 3)

PaceMate runs on alwaysdata next to TrailSense, so both systems are on the public internet over HTTPS and can call each other
(the FEUP server is not reachable from outside without the VPN, and a server cannot use the VPN).
Nothing in the code changes: PaceMate reads its settings from `config/config.local.php` on the server (git-ignored).
Replace `<account>` with your alwaysdata account name everywhere below.

## 1. Database
alwaysdata admin → **Databases → PostgreSQL → Add a database** (e.g. `<account>_pacemate`). The user is created with it; note the password.
Host: `postgresql-<account>.alwaysdata.net`, port 5432, schema `public`.

## 2. Code
alwaysdata admin → **Remote access → SSH**: enable password login for your SSH user. Then:
```bash
ssh <account>@ssh-<account>.alwaysdata.net
git clone https://github.com/<you>/<repo>.git pacemate      # private repo: use a GitHub personal access token as password
cd pacemate
```
(Without GitHub: upload the zip with SFTP to the home folder and run `unzip PaceMate_MVP-A3.zip && mv PaceMate_MVP pacemate`.)

## 3. Settings (on the server only, never in Git)
`nano ~/pacemate/config/config.local.php`:
```php
<?php
return [
    'DB_HOST' => 'postgresql-<account>.alwaysdata.net',
    'DB_PORT' => '5432',
    'DB_NAME' => '<account>_pacemate',
    'DB_SCHEMA' => 'public',
    'DB_USER' => '<account>',
    'DB_PASSWORD' => '<database password>',

    // Integration with TrailSense (docs/INTEGRATION.md §3.3, §6)
    'TRAILSENSE_API_URL' => 'https://amanesenx.alwaysdata.net/api/v1',
    'TRAILSENSE_API_KEY' => '<key A>',          // = TrailSense PARTNER_KEY_PACEMATE
    'PARTNER_KEY_TRAILSENSE' => '<key B>',      // = TrailSense PACEMATE_API_KEY
    'APP_PUBLIC_URL' => 'https://<account>.alwaysdata.net',
];
```
Generate each key once with `php -r "echo bin2hex(random_bytes(24));"` and send them to the TrailSense team privately.

## 4. Tables and demo data
```bash
cd ~/pacemate && php scripts/install.php          # tables + migrations, demo data if the database is empty
php scripts/install.php --seed                    # before recording the demo: fresh demo data, run dates relative to today
```

## 5. Site
alwaysdata admin → **Web → Sites → Add a site**: type **PHP** (version 8.3), address `<account>.alwaysdata.net`,
root directory **`/pacemate/public`** (only `public/` is reachable from the web). Force HTTPS in the site's SSL tab.
Open `https://<account>.alwaysdata.net` → log in as `ana.runner@example.com` / `pacemate123`.

## 6. TrailSense side
In the TrailSense site's environment variables (alwaysdata → Web → Sites → TrailSense → Environment):
`PARTNER_KEY_PACEMATE=<key A>`, `PACEMATE_API_KEY=<key B>`, `PACEMATE_API_URL=https://<account>.alwaysdata.net/api.php`.

## 7. Check
```bash
curl -s "https://<account>.alwaysdata.net/api.php?route=/partner/v1/trail-runs"                 # 401: key required
curl -s -H "X-API-Key: <key B>" "https://<account>.alwaysdata.net/api.php?route=/partner/v1/trail-runs&trail_id=3"   # JSON list
php tests/e2e/cross_system.php https://<account>.alwaysdata.net https://amanesenx.alwaysdata.net   # on your computer: all 15 checks pass
```

## Updates
`ssh` in, then `cd ~/pacemate && git pull && php scripts/install.php`.
