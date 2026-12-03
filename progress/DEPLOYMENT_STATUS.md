# Deployment status

**Deployed to the server 2026-12-03, NOT live yet — two blockers (user action):**
1. **Root Directory wrong (security).** CloudPanel serves the project folder instead of `public/`. Checked via the server IP with the Host header:
   - `/.env`, `/composer.json`, `/artisan` → 200
   - `/login` → 404

   Fix: Site → Settings → Root Directory = `pos.devonlinetestserver.com/public`.

   Because `.env` was downloadable (only by someone who knew the hostname; DNS never resolved and the cert is self-signed), rotate afterwards:
   - DB password
   - `APP_KEY` (`php artisan key:generate --force`, then `optimize`)
   - admin password (`pos:admin`)
2. **No DNS record.** `pos` does not exist on the Hostinger nameservers (`ns1/ns2.dns-parking.com`). It needs an A record → the VPS IP. `hubcrm.devonlinetestserver.com` = 72.60.125.95, which is probably the same VPS; confirm with `curl -4 ifconfig.me`. Then issue the Let's Encrypt cert. The current cert is self-signed.

**Script fix:** `deploy/server-deploy.sh` now runs its live check against 127.0.0.1 with the site's hostname, so it catches a wrong root or an exposed `.env` even before DNS exists. The old check went through DNS, got `000`, and stayed silent.

Runs locally via `start-dev.bat` → http://127.0.0.1:8110.

Full guide: `docs/DEPLOYMENT.md`.

**Target:** CloudPanel site `pos.devonlinetestserver.com` (folder `/home/devonlinetestserver-pos/htdocs/pos.devonlinetestserver.com`, empty apart from the placeholder `index.php`).

**One-command deploy** (`deploy/server-deploy.sh`, 2026-12-03) handles both the install and later updates; see the guide for the command.
- **Verified in Git Bash:**
  - fresh folder with only the placeholder `index.php`: clone, composer, npm build, `.env` with a random `ADMIN_PATH` and admin password, migrate, seed, optimize and `--demo` all OK
  - re-run as an update: maintenance mode, pull, rebuild, migrate and up; the live check reported `/login` 200 and `.env` 404
  - wrong DB password: clear error, and the site came back up
- **Not testable here:** the root → site-user re-run and the Node.js auto-download (Linux only).

## Deployment kit (2026-12-03)
- **`deploy/build-release.ps1`** builds `release/pos-<date>.zip` (about 10 MB, ignored by git). It contains:
  - production `vendor/` (`--no-dev`) and the compiled `public/build`
  - no tests, docs or `.env`
  - forward-slash zip paths, via `tar.exe`, so it unpacks correctly on Linux hosting
- **`.env.production.example`** is the production template: `APP_DEBUG=false`, MySQL, secure and encrypted session cookie, daily logs at warning level, demo logins off.
- **`AppServiceProvider`** forces `https` URLs in production when `APP_URL` is https, so private links stay https behind a proxy.
- **Commands:**
  - `pos:demo` creates or refreshes the two client demo logins.
  - `pos:demo-remove [--reset-data]` deletes them.
  - `pos:admin {email}` creates a live admin or gives an existing one a new password.
- **Verified 2026-12-03 as a production install from the zip.** Setup:
  - extracted into a clean folder, fresh MySQL DB, `APP_ENV=production`
  - `key:generate`, `migrate`, `db:seed`, `optimize` (config, route and view caches) all OK
  - `pos:demo` OK
  
  Results:
  - login 200; admin path as a guest 404; `/register` and `/up` 404
  - HSTS, CSP and DENY headers present
  - demo admin: dashboard, users and calculator editor 200, "Demo mode" bar shown
  - demo user: private link and both calculators 200; admin 404; built assets 200
  - `pos:demo-remove --reset-data` removed 2 accounts and ended the demo user's session (302 to login)
  - no log errors
  
  The scratch DB was dropped afterwards.

## Go-live order
Build the zip → upload → `.env` → migrate/seed/optimize → HTTPS → `pos:demo` for the client → after sign-off: `pos:demo-remove` (or Dashboard → Remove demo accounts) → create the real staff users.

## Rollback
- Back up the DB before each update.
- Calculator configs have their own history (Admin → Calculators → History).
- The `is_demo` migration has a working `down()`.

## 2026-12-03 Live check — pos.devonlinetestserver.com (72.60.125.95, nginx/CloudPanel)
- DNS resolves. HTTP → HTTPS 301 OK.
- **Site root points at the project folder, not `public/`**: `/` 403 (no index file), `/public/index.php` 302 → `/public/index.php/login`.
- **Exposed files (200):** `/.env` (1234 bytes), `/composer.json`, `/artisan`, `/README.md`, `/deploy/…`. `.git` 403. Treat every value in that `.env` as leaked (APP_KEY, DB password, ADMIN_PATH, mail credentials if set).
- Certificate is self-signed (CN=pos.devonlinetestserver.com); no Let's Encrypt yet.
- Fix: CloudPanel → Site → Settings → Root Directory `…/public`; issue Let's Encrypt; rotate APP_KEY, DB password, ADMIN_PATH (and SMTP password if set); `php artisan optimize`. Then re-check `/.env` = 404.
- **Later 2026-12-03:** root fixed (`/.env` etc. → 404), app reachable. `pos:admin` + `pos:demo` run on the server.
- **Live Firefox run** (`tests/firefox/live.mjs`, demo admin + demo user + throwaway user): 66/68 pass, no 5xx, no app console errors. Calculators restored to their pre-test versions, branding put back, throwaway user deleted; demo accounts untouched.
- Open on the server:
  - CloudPanel vhost adds its own `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: same-origin`, `X-XSS-Protection`, `X-Content-Type-Options`, `X-Permitted-Cross-Domain-Policies` → duplicates the app's stricter headers. Remove those `add_header` lines in Sites → pos → Vhost.
  - Certificate still self-signed → issue Let's Encrypt.
  - Rotate APP_KEY / DB password / ADMIN_PATH (were exposed); `admin@email.com` password was posted in chat → change it; delete `you@youremail.com`.

## Monthly records — deployed 2026-12-04 (commit 1dae3b0); live Firefox 79/81, records 13/13
- New migration `2026_12_03_000200_create_monthly_records_table`, new composer packages (dompdf, openspout), new assets.
- Deploy = commit + push, then re-run the one-command deploy on the server (it pulls, installs, builds, migrates, optimizes). PHP `dom` + `zip` required (checked by the script).
- After deploy: re-run `node tests/firefox/live.mjs` and try Save this month as the demo user, then Admin → Monthly records → Excel/PDF.
