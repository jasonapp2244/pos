# Project state — POS (Pay Overview for Sales) Portal

_Last updated: 2026-12-03 (deployment kit + demo accounts)_

## Status
Version 1 is complete and **ready to deploy** (`docs/DEPLOYMENT.md`, `deploy/build-release.ps1`). It is not deployed yet; waiting on hosting and domain. Git: branch `main` → `origin` https://github.com/jasonapp2244/pos (public; renamed from `pso` on 2026-12-03, the old URL redirects), first pushed 2026-12-03 at `73f027c`.

## What exists
- The two original static calculators were turned into one Laravel 12 portal. The originals are kept in `docs/original/` as the reference spec.
- **Roles:**
  - **admin**: edits everything.
  - **user**: view-only, and sees only the calculators assigned to them.
- **Access:**
  - Each user has a unique 40-character link, `/c/{slug}`, and must also sign in. The link only works for its owner; anyone else gets a 404.
  - The admin panel is at a secret prefix (`ADMIN_PATH` in `.env`; never write its value in committed files).
- **Fully dynamic.** Every constant and every word of both calculators is editable in Admin → Calculators:
  - rate, currency and formats, paydays
  - payouts
  - growth rules and window
  - designations, tiers and retention
  - example data
  - about 60 texts per calculator
- **Editor safety:**
  - Preview without saving.
  - Every save is versioned and can be restored.
  - "Reset to original values".
  - Audit log.
- **Branding:** name and colours, in Admin → Branding.
- **Security:**
  - No registration, no public password reset, no `/up` route, file-serving routes disabled.
  - Login throttle of 5 per minute.
  - Session hash check, so a password reset logs the user out everywhere. Deactivating an account signs it out.
  - Headers: CSP (same-origin scripts only), noindex, DENY frames, no-referrer. `robots.txt` disallows everything.

## UI round 2 (2026-12-02)
- **Look and feel.** Recreated the SmartHR admin style (white sidebar, orange `#F26522`, Roboto, soft tinted badges, KPI cards, split-screen login) with **our own CSS**.
  - The reference folder `E:\template\smar-crm-b-5\...` is a wget mirror of a paid ThemeForest demo, so it is used for reference only. No files were copied, and the user agreed.
  - Icons: Tabler Icons (MIT). Fonts: Roboto and Space Grotesk via `@fontsource` (OFL), self-hosted.
  - The CSP is now `'self'` only, with no Google Fonts.
- **Admin pages:**
  - sidebar shell with a mobile off-canvas menu
  - light/dark/auto theme, set by `public/js/theme.js` before first paint
  - status messages as toasts
  - dashboard: KPIs, a 14-day sign-in bar chart, calculator cards, newest users, activity timeline, quick actions
  - users list with filter chips
  - user form:
    - generate strong password, show/hide, strength hint
    - calculator access as choice cards
    - a **one-time credentials card** after create or password reset (copy all / WhatsApp / email)
  - calculator editor: sticky section nav, group chips for texts, unsaved-changes badge and leave warning, sticky action bar
  - branding page with live preview
  - audit log filters (action, person, date range)
- **User pages:**
  - top bar with calculator tabs, theme toggle and account menu
  - welcome page with calculator cards
  - calculator toolbar: Start over, Load example, Print / save PDF
  - sticky total bar on phones
  - print stylesheet
- **Local only:** demo-account quick-fill on the login page. It appears only when `APP_ENV=local` and `SHOW_DEMO_LOGINS=true`.
- **Branding defaults are now orange.** Two bugs fixed:
  - The branding cache key now changes with the defaults, so stale colours are never served.
  - The admin stylesheet no longer overrides the Branding colours.

## Demo accounts for client testing (2026-12-03)
- `users.is_demo` flag.
- `php artisan pos:demo` creates `demo.admin@<APP_URL host>` (admin) and `demo.user@…` (view only, both calculators) with fresh passwords. Re-running it gives new passwords.
- Users created **by** a demo admin are demo too.
- A demo admin cannot edit, disable, delete or re-link real admins, and cannot remove the demo accounts (403).
- Removal:
  - Admin dashboard "Demo mode" bar → **Remove demo accounts**, with an optional reset of calculators and branding. Only a real admin can use it.
  - or `php artisan pos:demo-remove [--reset-data]`
  
  It refuses if no real active admin exists, ends the demo sessions, and writes the audit entries `demo.created` / `demo.removed`.
- `php artisan pos:admin {email}` creates a live admin, or gives an existing one a new password.
- Code: `app/Support/DemoAccounts.php`, `app/Console/Commands/`, `Admin\DemoController`.

## Decisions / assumptions
- **Negative second payment.** When cancelled clients claw back more than the second 50%, the card shows PKR 0 plus "PKR X carried to your next payment". The original showed a negative amount. Totals still show the net figure, as before.
- **Session cookie.** It uses `SameSite=lax`, not `strict`, so a private link opened from WhatsApp or email doesn't force a fresh login every time.
- **Admin access.** Admins can open every calculator, including ones switched off. Users see only active calculators that are assigned to them.

## Local accounts
- Admin: `ADMIN_EMAIL` / `ADMIN_PASSWORD` in `.env`.
- Demo user: `DEMO_USER_EMAIL` / `DEMO_USER_PASSWORD` in `.env`.

## Key files
See `CLAUDE.md` → "Where things live".
