# Deployment status

**Not deployed.** Runs locally only: `start-dev.bat` → http://127.0.0.1:8110.

## Before going live
1. Server: PHP 8.2+ (pdo_mysql, mbstring, openssl), MySQL 8 / MariaDB, HTTPS.
2. `.env`:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://…`
   - `SESSION_SECURE_COOKIE=true`
   - a new random `ADMIN_PATH`
   - `ADMIN_EMAIL` and a strong `ADMIN_PASSWORD`
   - DB credentials
3. Commands:
   - `composer install --no-dev --optimize-autoloader`
   - `npm ci && npm run build`
   - `php artisan migrate --force && php artisan db:seed --force`
   - `php artisan config:cache && php artisan route:cache && php artisan view:cache`
4. The web root must point at `public/` only.
5. After the first login, the admin creates users. Remove `ADMIN_PASSWORD` from `.env` afterwards. It is only read by the seeder.
6. Rollback: the calculator config has its own version history (Admin → Calculators → History). Back up the database before deploying.
