# POS — Pay Overview for Sales

A private earnings portal for sales teams. Staff open the **Lead Gen** and **Closer** calculators. Admins control every rate, rule and piece of text in them.

- **Two roles.**
  - **Admin**: edits everything: rates, tiers, designations, payouts, growth rules, every label and message, branding and users.
  - **User**: view only. A user can enter their own numbers in the calculators assigned to them, but can't change any rule.
- **Private access.** There are no public pages and no sign-up.
  - The admin creates each account.
  - Every user gets a unique private link and must also sign in.
  - The admin area sits at a secret address (`ADMIN_PATH`), and anyone else sees "page not found".
- **Fully dynamic.** Rules live in the database as validated JSON. Every save is versioned, so the admin can preview, restore or reset to the original values.
- **Easy logins.** The admin can generate a strong password. A one-time card then shows the login details, with Copy all / WhatsApp / Email buttons.

## Stack
- Laravel 12, PHP 8.2, MySQL
- Admin panel: Blade + Bootstrap 5
- Calculators: plain CSS/JS
- Build: Vite
- Icons: Tabler Icons (MIT). Fonts: Roboto and Space Grotesk, self-hosted via `@fontsource` (OFL). No external CDNs; the content security policy is `'self'`.

## Run locally
```bash
composer install
npm install && npm run build
cp .env.example .env            # then set DB_*, ADMIN_PATH, ADMIN_EMAIL, ADMIN_PASSWORD
php artisan key:generate
php artisan migrate --seed      # creates the admin and the two calculators with their original values
php artisan serve --port=8110
```
On Windows, `start-dev.bat` does the same and opens the browser.

## Deploy and client demo
See **`docs/DEPLOYMENT.md`** for the full steps. On a Linux server (CloudPanel) the whole install, and every later update, is one command run in the site folder:
```bash
curl -fsSL https://raw.githubusercontent.com/jasonapp2244/pos/main/deploy/server-deploy.sh | bash -s -- --demo
```

- Build the package: `powershell -ExecutionPolicy Bypass -File deploy\build-release.ps1`
- Configure the server from `.env.production.example`.
- Demo accounts:
  - `php artisan pos:demo` creates two client test logins: one admin, one view-only user.
  - `php artisan pos:demo-remove [--reset-data]` deletes them after testing. The same is available from the admin dashboard.
- `php artisan pos:admin you@company.com` creates the live admin.

## Tests
| Command | What it checks |
|---|---|
| `php artisan test` | Access control, editor validation, users, UI features (PHPUnit) |
| `npm run test:js` | Calculator maths (`compute()`), using config from `app/Calculators/Definitions.php` |
| `npm run test:e2e` | Playwright in Chromium and Firefox. Includes a **parity** check against the original calculators in `docs/original/` |
| `npm run test:firefox` | Both-roles click-through in the installed Firefox |

The browser tests need the dev server running on `:8110`.

## Project notes
- `app/Calculators/Definitions.php` is the single source of truth: the original values plus the schema for the admin editor.
- `CLAUDE.md` holds the working rules. `progress/` holds the project state and test status.
- Never commit `.env`. It holds the admin password and the secret admin path.
