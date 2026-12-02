# TODO

## Open
- [ ] Confirm the "carried to next payment" behaviour with the client. The original showed a negative second payment. Changing it back is one line in `resources/js/calculators/closer.js`.
- [ ] Set `SHOW_DEMO_LOGINS=false` (or remove it) on the server. It is ignored outside local anyway.
- [ ] Push `deploy/server-deploy.sh`, then run the one-command deploy on pos.devonlinetestserver.com (set the Root Directory to `/public` and turn on SSL in CloudPanel first)
- [ ] (old) Decide on hosting and domain, then follow `docs/DEPLOYMENT.md`: build the zip, upload, `.env` from `.env.production.example`, migrate/seed/optimize, HTTPS.
- [ ] On the server: `php artisan pos:demo` and send the two logins to the client. After sign-off: `pos:demo-remove` (add `--reset-data` if their test edits should go).
- [ ] Decide whether the GitHub repo should be private (it is public: client rules and `docs/original/` are visible).
- [ ] Optional: two-factor login for admins.
- [ ] Optional: let users save their monthly entries (needs a PHP mirror of `compute()` if results must be trusted server-side).

## Done (2026-12-03, deployment kit)
- [x] Demo accounts (`is_demo`): `pos:demo`, `pos:demo-remove`, `pos:admin`; dashboard "Remove demo accounts"; Demo filter/badge; demo admin can't touch real admins
- [x] `deploy/build-release.ps1`, `.env.production.example`, `docs/DEPLOYMENT.md`, https URLs in production; verified as a production install from the zip

## Done (2026-12-02, UI round 2)
- [x] SmartHR-style admin and user UI, credentials card, theme switch, toolbar, phone total bar, self-hosted fonts

## Done (2026-12-02)
- [x] Laravel 12 scaffold, MySQL DB, Bootstrap 5 admin, Vite build
- [x] Roles, unique per-user links, login, throttle, security headers, hidden admin path
- [x] Schema-driven calculator editor: validation, preview, versions, restore, reset, audit
- [x] Calculator JS rewritten as config-driven `compute()`, matching the originals in every tested case
- [x] Users CRUD, enable/disable, new link, delete; branding; audit log; change own password
- [x] PHPUnit, node unit, and Playwright tests (parity + admin flow + console) in Chromium and Firefox
