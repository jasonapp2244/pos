# POS (Pay Overview for Sales) Portal

Formerly "Craftpay Earnings Calculator Portal". The brand name shown to users is set in Admin → Branding.

Private Laravel 12 portal that hosts the Lead Gen and Closer earnings calculators.
**Admin** edits every rule, number and word. **User** can only open and use the
calculators assigned to them, through a unique private link plus their own login.

## Stack
- Laravel 12, PHP 8.2, MySQL (XAMPP) database `earning_calculator`. Tests run on in-memory SQLite.
- Admin UI: Blade + Bootstrap 5 (Vite), styled after SmartHR (reference only; no template files copied). Calculator pages: Blade + plain CSS/JS ported from the originals.
- Icons: `@tabler/icons-webfont` (MIT). Fonts: `@fontsource/roboto`, `@fontsource/space-grotesk` (self-hosted, OFL). No external CDNs; the CSP is `'self'`.
- Brand colours: `partials/head.blade.php` writes the Branding settings as CSS variables. Never hard-code the brand colour in CSS; use `var(--brand)` / `var(--teal)`.
- Parity hooks: keep every calculator result/input id and the text of `.grid label, h2, .hint, .add, .seg button, option, .lines span:first-child`. Put new calculator controls outside `.grid`.
- Dev server: `start-dev.bat` → http://127.0.0.1:8110 (opens the default browser).

## Where things live
- `docs/original/*.html`: the two original static calculators. This is the **reference spec**; never edit them.
- `app/Calculators/Definitions.php`: **single source of truth**. `defaults()` holds the original values (used by the seeder and "Reset"). `schema()` drives the admin editor, its validation and type casting.
- `app/Calculators/ConfigValidator.php`: schema-derived rules plus cross-checks (tiers ascending from 0%, unique keys, a 0% retention row, one Pre and one Top).
- `resources/js/calculators/{core,leadgen,closer}.js`: pure `compute(config, input)` maths (no DOM). `resources/js/calculator.js` is the DOM layer.
- Config is stored as JSON in `calculators.config`. Every save snapshots to `calculator_versions`; actions go to `audit_logs`.

## Rules for changes
- Adding a new rule or text:
  1. Add it to `defaults()` **and** `schema()` (texts only need `defaults()['texts']`).
  2. Use it in the JS.
  3. Existing DB rows don't get the new key automatically. Add a migration or seeder step that merges it, or use Admin → Reset.
- Calculator text keys keep their leading and trailing spaces (they are joined together). `bootstrap/app.php` excludes them from `TrimStrings`. Keep that.
- Admin text is escaped everywhere; only `**bold**` becomes `<b>`. Never render config with `{!! !!}` or raw `innerHTML`.
- Security model:
  - Admin path is `ADMIN_PATH` in `.env`. Guests and users get a 404 there.
  - `/c/{slug}` must match the signed-in user's own slug, or it returns 404.
  - There is no registration and no public password reset.
  - The CSP allows only same-origin scripts. Don't add inline `<script>` tags; JSON data blocks (`type="application/json"`) are fine.
- Test identities: the admin from `ADMIN_EMAIL` in `.env` and `+suffix` aliases of it (tests build them from `.env`; never commit real addresses).

## Verify (definition of done)
1. `php artisan test`: PHPUnit (access control, admin editor, validation, users).
2. `npm run test:js`: `compute()` unit tests, with config read from `Definitions.php`.
3. `npm run build`
4. With the dev server running, `npm run test:e2e`: Playwright in Chromium and Firefox. It covers:
   - **parity**: 43 scenarios plus both examples, original HTML against the new page
   - the admin → user flow
   - a check for console errors and CSP violations
5. `php artisan route:list` whenever routes change.
6. `npm run test:firefox` (dev server running): both-roles click-through in the INSTALLED Firefox, 61 checks, cleans up after itself. Output goes to `tests/firefox/output/` (gitignored).

## Production Engineering Rules
- Read `progress/PROJECT_STATE.md` before starting; update `progress/*.md` before ending a session.
- Final report format: STATUS / CHANGED / TESTED / VERIFIED / KNOWN ISSUES / GIT / NEXT TASK / STATE FILES UPDATED.
- Never report done over failing or unrun checks.
