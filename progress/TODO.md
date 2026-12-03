# TODO

## Open
- [ ] Confirm the "carried to next payment" behaviour with the client. The original showed a negative second payment. Changing it back is one line in `resources/js/calculators/closer.js`.
- [ ] Set `SHOW_DEMO_LOGINS=false` (or remove it) on the server. It is ignored outside local anyway.
- [ ] Push `deploy/server-deploy.sh`, then run the one-command deploy on pos.devonlinetestserver.com (set the Root Directory to `/public` and turn on SSL in CloudPanel first)
- [ ] (old) Decide on hosting and domain, then follow `docs/DEPLOYMENT.md`: build the zip, upload, `.env` from `.env.production.example`, migrate/seed/optimize, HTTPS.
- [ ] On the server: `php artisan pos:demo` and send the two logins to the client. After sign-off: `pos:demo-remove` (add `--reset-data` if their test edits should go).
- [ ] Decide whether the GitHub repo should be private (it is public: client rules and `docs/original/` are visible).
- [ ] Optional: two-factor login for admins.
- [ ] Go live with Monthly records: commit + push, then on the server re-run `deploy/server-deploy.sh` (pull, composer, build, migrate). Server PHP needs `dom` + `zip`.
- [ ] Optional: lock months older than N months against re-saving (today staff can re-save any month; every change is audited and counted).

## Done (2026-12-03, monthly records)
- [x] Save this month / Saved months / growth auto-fill; server-side engine with JS parity test; admin Monthly records with filters, Not saved yet, detail, delete; Excel + PDF exports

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

## Live server follow-ups (2026-12-03, after the live Firefox run)
- [ ] CloudPanel → Sites → pos → Vhost: remove the panel's `add_header` security lines (they duplicate X-Frame-Options/Referrer-Policy with weaker values).
- [ ] Issue Let's Encrypt (certificate is self-signed).
- [ ] Rotate APP_KEY, DB password, ADMIN_PATH (exposed while the root pointed at the project folder), then `php artisan optimize` and re-run `pos:demo`.
- [ ] Change the `admin@email.com` password (posted in chat) / move it to a real address; delete `you@youremail.com`.
