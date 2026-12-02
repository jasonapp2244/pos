# TODO

## Open
- [ ] Confirm the "carried to next payment" behaviour with the client. The original showed a negative second payment. Changing it back is one line in `resources/js/calculators/closer.js`.
- [ ] Set `SHOW_DEMO_LOGINS=false` (or remove it) on the server. It is ignored outside local anyway.
- [ ] Decide on hosting and domain. Then:
  - set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`
  - generate a new `ADMIN_PATH`
  - set a strong `ADMIN_PASSWORD`
  - run `npm run build`
- [ ] Put the project under git (no repo yet) when the user asks.
- [ ] Optional: two-factor login for admins.
- [ ] Optional: let users save their monthly entries (needs a PHP mirror of `compute()` if results must be trusted server-side).

## Done (2026-12-02, UI round 2)
- [x] SmartHR-style admin and user UI, credentials card, theme switch, toolbar, phone total bar, self-hosted fonts

## Done (2026-12-02)
- [x] Laravel 12 scaffold, MySQL DB, Bootstrap 5 admin, Vite build
- [x] Roles, unique per-user links, login, throttle, security headers, hidden admin path
- [x] Schema-driven calculator editor: validation, preview, versions, restore, reset, audit
- [x] Calculator JS rewritten as config-driven `compute()`, matching the originals in every tested case
- [x] Users CRUD, enable/disable, new link, delete; branding; audit log; change own password
- [x] PHPUnit, node unit, and Playwright tests (parity + admin flow + console) in Chromium and Firefox
