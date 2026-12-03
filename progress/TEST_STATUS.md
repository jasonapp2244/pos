# Test status

_Last run: 2026-12-03, after Monthly records (local, Windows 10, PHP 8.2.12, Node 22.18)_

| Suite | Command | Result |
|---|---|---|
| PHPUnit (feature + unit) | `php artisan test` | **72 passed** (676 assertions), incl. new `MonthlyRecordsTest` (12) |
| Calculator maths + PHP/JS parity | `npm run test:js` | **14 passed** (incl. 1,050 generated months PHP = JS) |
| Build | `npm run build` | OK |
| Browser E2E | `npm run test:e2e` (server on :8110) | **121 passed, 1 skipped** (clipboard check is Chromium-only) |
| Installed Firefox, both roles | `npm run test:firefox` (server on :8110) | **81 passed** (new `records` section: 13) |
| **Live site** Firefox, both roles (2026-12-04, Monthly records deployed) | `node tests/firefox/live.mjs` (creds via env, see file header) | **79 / 81 passed**, 0 × 5xx; records section 13/13 (save, re-save, reload, admin list/filters/detail, PDF+Excel, delete). 2 fails = duplicate X-Frame-Options/Referrer-Policy from the CloudPanel vhost (server config, not app) |
| Release package | `deploy/build-release.ps1` + production install from the zip | OK (see DEPLOYMENT_STATUS.md) |
| Routes | `php artisan route:list` | 34 routes (new: `POST /c/{slug}/{calculator}/records`, admin `records` index/show/pdf/destroy/export) |

## E2E coverage
- **`parity.spec.mjs`**: the original HTML and the new page get identical inputs.
  - Covered: both opening examples, 21 Lead Gen scenarios, 22 Closer scenarios.
  - Compared: every result, date, tier card, nudge, growth message and label.
  - The one allowed difference (negative second payment → PKR 0 + "carried") is asserted explicitly.
- **`admin-flow.spec.mjs`**:
  - an unchanged save round-trips exactly
  - invalid rules are rejected
  - preview doesn't save
  - rate, text and new designation edits show up on the user page
  - user creation, then private link → login
  - view-only checks: admin area, other slug and unassigned calculator all return 404
  - a regenerated link kills the old one
  - cleanup
- **`console.spec.mjs`**: every admin and calculator page loads with no JS errors or CSP violations, and the repeater add/remove works.

- **`ui.spec.mjs`**:
  - Start over / Load example on both calculators
  - the phone total bar mirrors the result
  - the theme switch persists
  - the password generator
  - Copy all puts email, password and link on the clipboard
  - demo-login quick-fill
- **`AdminUiTest.php`**:
  - the credentials card shows once, after create or reset only
  - demo logins appear only in local + flag
  - dashboard series
  - user and audit filters
  - user portal toolbar

## Installed Firefox run, both roles (2026-12-02)
- **Setup:** the user's own Firefox 161.0.1 (`C:\Program Files\Mozilla Firefox\firefox.exe`), in a visible window, driven by puppeteer-core over WebDriver BiDi with a throwaway profile.
- **Result: 61 / 61 PASS.**

| Area | Checks | What was covered |
|---|---|---|
| Admin | 33 | sign-in and errors, demo fill, dashboard and quick actions, every sidebar page, theme, profile menu, phone menu, user filters/search, create user + credentials card (shown once), edit, password reset card, new link, disable/enable, self-protection, editor (filter, groups, use original, dirty badge, repeater rows, invalid rejected, preview not saved, save visible to users, restore, reset), branding (preview, invalid, save shows everywhere, defaults), audit filters, own password |
| User (view only) | 18 | link → login → back, welcome page, both calculators (Sara PKR 84,000, Ali PKR 248,000), designation, dates, add/remove deal, rentals/buyouts shared and own, tiers and nudge, growth up/stay/down, clawback and retention, toolbar (Start over, Load example, Print), phone total bar, theme, account menu, 404 on admin pages, other slugs and admin POSTs |
| Cross-role | 5 | new user lands on their only calculator; unassigned calculator 404; admin switches a calculator off → user 404 → on again; disabled mid-session → signed out; password reset → old session out, new password works |
| Security | 5 | no register/reset/up routes, robots, admin 404 for guests, privacy headers + CSP, login throttle, admin HTML shown as text (not run) |

- **Harness issues found while building the run (not app bugs):**
  - In Firefox, a synthetic `submit` event really submits a form.
  - A mouse click on the sticky top bar can miss after the page scrolls.
  - The runner now uses direct element clicks and the page's own leave-prompt handling.
- **Data:** test data was cleaned up afterwards. Calculator configs and branding match the pre-run snapshot.
- **Unrelated accounts:** `test@gmail.com` and `test2121@gmail.com` were created during the run by someone other than the script, so they were left in place.

## Bugs found by tests and fixed
- Laravel `TrimStrings` stripped the leading spaces from text pieces (e.g. `" + rentals"`). Those text keys are now excluded in `bootstrap/app.php`. Regression test: `test_text_leading_spaces_are_preserved`.
- The preview button sent the form's `PUT` spoof to a POST-only route. The route now accepts both.
- A UTF-8 BOM, written by PowerShell 5.1 `Set-Content`, sat in `routes/web.php` and `.env` and leaked into every response. It has been stripped.
- Branding colours were ignored in the admin panel (its stylesheet overrode them), and a stale cache kept the old teal on the calculators. Both are fixed, with a regression assertion in `AdminUserTest`.
- A Firefox console error came from a cancelled Google Fonts download. Fixed by self-hosting the fonts.
