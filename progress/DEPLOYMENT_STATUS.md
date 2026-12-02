# Deployment status

**Ready to deploy, not deployed yet.** Waiting on the hosting and domain decision. Runs locally via `start-dev.bat` → http://127.0.0.1:8110.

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
