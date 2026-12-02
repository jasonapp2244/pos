# Deploying PSO

The server needs **PHP 8.2+** (extensions: pdo_mysql, mbstring, openssl, tokenizer, xml, ctype, fileinfo, bcmath) and **MySQL 5.7+ / MariaDB 10.3+**. No Composer or Node is needed on the server: the release package already contains `vendor/` and the compiled CSS/JS.

## 1. Build the package (on this PC)
```powershell
powershell -ExecutionPolicy Bypass -File deploy\build-release.ps1
```
Output: `release\pso-<date>.zip` (about 10 MB). It contains production packages only, with no tests, no docs and no `.env`.

## 2. Upload and configure (on the server)
1. Create a MySQL database and a database user.
2. Upload the zip to a folder **outside** the public web root (for example `/home/<account>/pso`) and extract it there.
3. Point the domain's **document root at the `public/` folder**.
   - **cPanel:** Domains → your domain → Document Root → `pso/public`.
   - If the document root cannot be changed, use a subdomain whose root you can set. Do not move `public/` contents up a level: that exposes `.env`.
4. Copy `.env.production.example` to `.env` and fill in:
   - `APP_URL`: the full `https://` address
   - `DB_*`: the database details
   - `ADMIN_PATH`: a long random word; the admin panel lives at `https://domain/<ADMIN_PATH>`
   - `ADMIN_EMAIL` / `ADMIN_PASSWORD`: the first **live** admin
5. Run these once (cPanel → Terminal, or SSH):
   ```bash
   php artisan key:generate --force
   php artisan migrate --force
   php artisan db:seed --force      # calculators with the original values + the live admin from .env
   php artisan optimize             # caches config, routes and views
   ```
6. Make `storage/` and `bootstrap/cache/` writable by PHP (usually `chmod -R 775 storage bootstrap/cache`).
7. Turn on HTTPS (cPanel → SSL/TLS Status → AutoSSL). The site sends HSTS and secure cookies in production, so it must run on https.

After any later change to `.env`, run `php artisan optimize` again.

## 3. Client testing with two demo accounts
```bash
php artisan pso:demo                 # optional: --domain=client.com for the login emails
```
This prints two logins. The passwords are shown only once.

| Account | Can do |
|---|---|
| `demo.admin@…` | Everything in the admin panel: users, calculators, branding, audit log |
| `demo.user@…` | View only: both calculators, through the private link |

- Running the command again gives both accounts **new passwords**.
- Every user the demo admin creates is also marked **Demo**, so the test data goes away with the demo accounts.
- The demo admin **cannot** edit, disable or delete the real admin accounts, and cannot remove the demo accounts.
- While demo accounts exist, the dashboard shows a "Demo mode" bar, and Users has a **Demo** filter.

Message to send the client (fill in from the command output):
```
PSO test access
Sign in: https://<domain>/login

Admin (edit everything): demo.admin@<domain> / <password>
   Admin panel after sign-in: https://<domain>/<ADMIN_PATH>
Staff user (view only):   demo.user@<domain> / <password>
   Private link: https://<domain>/c/<link>
```

## 4. After testing: go live
1. Make sure a **real** admin exists. The one from `.env` (seeded in step 2) counts. To add another, or to get a new password for one:
   ```bash
   php artisan pso:admin owner@company.com --name="Owner Name"
   ```
2. Remove the demo accounts, in either place:
   - **Admin panel:** sign in as the real admin → Dashboard → **Remove demo accounts**. Tick "Also reset calculators & branding" if the client's test edits should be discarded.
   - **Command line:**
     ```bash
     php artisan pso:demo-remove                 # demo accounts + users they created
     php artisan pso:demo-remove --reset-data    # also reset calculators + branding to the originals
     ```
   Removal signs the demo accounts out immediately. Real users and admins are never touched. A reset is saved in each calculator's history, so it can still be restored.
3. Create the real staff accounts in Admin → Users. Each one gets a one-time card with their login and private link.

## Updating later
1. Build a new package.
2. Upload it over the old files. Keep the server's `.env` and `storage/`.
3. Run:
   ```bash
   php artisan migrate --force && php artisan optimize
   ```

## Checklist before handing over
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` starts with `https://`
- [ ] `ADMIN_PATH` changed from the example and kept private
- [ ] `https://domain/login` loads, and `https://domain/<ADMIN_PATH>` shows "not found" until you sign in
- [ ] Demo accounts removed and real admin password changed after go-live
