#!/usr/bin/env bash
# One-command deploy for POS on a Linux server (CloudPanel or any PHP + MySQL host).
# The first run installs everything; every later run updates to the latest code on GitHub.
#
# Run it inside the site folder (as root or as the site user):
#   curl -fsSL https://raw.githubusercontent.com/jasonapp2244/pos/main/deploy/server-deploy.sh | bash
# Options:
#   --demo        also create (or refresh) the two client demo logins at the end
#   --dir=PATH    site folder, if not the current folder
# First-run answers can be given as environment variables instead of prompts:
#   DB_DATABASE, DB_USERNAME, DB_PASSWORD, ADMIN_EMAIL (and optional POS_URL, default https://<folder name>)
set -euo pipefail

REPO="${POS_REPO:-https://github.com/jasonapp2244/pos.git}"
SELF_URL="${POS_SELF_URL:-https://raw.githubusercontent.com/jasonapp2244/pos/main/deploy/server-deploy.sh}"
APP_DIR="${POS_DIR:-$PWD}"
DEMO=0
ARGS=("$@")

say()  { printf '\033[1;32m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m!!\033[0m %s\n' "$*" >&2; }
die()  { printf '\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }

on_error() { warn "Step failed at line $1 (exit $2). Fix the message above, then run the same command again."; }
trap 'on_error "$LINENO" "$?"' ERR

for arg in "$@"; do
  case "$arg" in
    --demo) DEMO=1 ;;
    --dir=*) APP_DIR="${arg#--dir=}" ;;
    -h|--help) sed -n '2,13p' "${BASH_SOURCE[0]:-/dev/null}" 2>/dev/null || true; exit 0 ;;
    *) die "Unknown option: $arg" ;;
  esac
done
[ -d "$APP_DIR" ] || die "Folder not found: $APP_DIR"
APP_DIR="$(cd "$APP_DIR" && pwd)"

has_tty() { { : < /dev/tty; } 2>/dev/null; }
ask() { # ask VAR "Question" [secret]
  local name="$1" prompt="$2" secret="${3:-}" value=""
  if [ -n "${!name+x}" ]; then return 0; fi
  has_tty || die "$name is not set and there is no terminal to ask. Run: $name=... followed by the same command."
  if [ -n "$secret" ]; then read -r -s -p "$prompt: " value < /dev/tty; echo; else read -r -p "$prompt: " value < /dev/tty; fi
  printf -v "$name" '%s' "$value"
}
first_install_questions() {
  say "First install: a few questions (database details are in the control panel → Databases)"
  ask DB_DATABASE "Database name"
  ask DB_USERNAME "Database user"
  ask DB_PASSWORD "Database password (hidden while typing)" secret
  ask ADMIN_EMAIL "Your admin email (for signing in)"
}

# ---- Never build the site as root: re-run as the folder's owner (the site user). ----
if [ "$(id -u)" -eq 0 ]; then
  trap - ERR
  owner="$(stat -c %U "$APP_DIR")"
  [ "$owner" != "root" ] || die "$APP_DIR is owned by root. Run this inside the site folder created by your control panel (cd /home/<site-user>/htdocs/<domain>)."
  # The site user's session has no terminal, so the first-install questions are asked here.
  [ -f "$APP_DIR/.env" ] || first_install_questions
  tmp="$(mktemp /tmp/pos-deploy.XXXXXX)"
  answers="$(mktemp /tmp/pos-answers.XXXXXX)"
  if [ -f "${BASH_SOURCE[0]:-}" ]; then cp "${BASH_SOURCE[0]}" "$tmp"; else curl -fsSL "$SELF_URL" -o "$tmp"; fi
  : > "$answers"
  for v in DB_DATABASE DB_USERNAME DB_PASSWORD ADMIN_EMAIL POS_URL POS_REPO; do
    if [ -n "${!v+x}" ]; then printf 'export %s=%q\n' "$v" "${!v}" >> "$answers"; fi
  done
  chown "$owner" "$tmp" "$answers"; chmod 700 "$tmp"; chmod 600 "$answers"
  say "Running as site user '$owner'"
  quoted=""; for a in "${ARGS[@]+"${ARGS[@]}"}"; do quoted+=" $(printf '%q' "$a")"; done
  set +e
  su - "$owner" -s /bin/bash -c "cd $(printf '%q' "$APP_DIR") && POS_ANSWERS=$answers bash $tmp --dir=$(printf '%q' "$APP_DIR")$quoted"
  rc=$?
  rm -f "$tmp" "$answers"
  exit $rc
fi

# Answers handed over by the root step above (private file, removed right after reading).
if [ -n "${POS_ANSWERS:-}" ] && [ -f "$POS_ANSWERS" ]; then
  # shellcheck disable=SC1090
  . "$POS_ANSWERS"
  rm -f "$POS_ANSWERS"
  REPO="${POS_REPO:-$REPO}"
fi

cd "$APP_DIR"
TOOLS="$HOME/.pos-tools"
mkdir -p "$TOOLS"
export PATH="$TOOLS/node/bin:$TOOLS:$PATH"

set_env() { # set_env KEY VALUE  (literal value, single-quoted when needed)
  local v="$2"
  case "$v" in *"'"*) die "$1 must not contain a single quote (')." ;; esac
  case "$v" in ''|*[!A-Za-z0-9._@:/+-]*) v="'$v'" ;; esac
  K="$1" V="$v" awk 'BEGIN{k=ENVIRON["K"]; v=ENVIRON["V"]; done=0}
    index($0, k"=")==1 { print k"="v; done=1; next } { print }
    END { if (!done) print k"="v }' .env > .env.tmp && mv .env.tmp .env
}
rand() { php -r 'do { $s = substr(str_replace(["+","/","="], "", base64_encode(random_bytes(32))), 0, (int) $argv[1]); } while (!preg_match("/[a-z]/",$s) || !preg_match("/[A-Z]/",$s) || !preg_match("/\d/",$s)); echo $s;' "$1"; }

# ---- 1. Requirements ----
command -v git >/dev/null || die "git is not installed."
command -v php >/dev/null || die "PHP is not installed."
php -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || die "PHP 8.2+ is needed (found $(php -r 'echo PHP_VERSION;')). Change the site's PHP version in the control panel."
# Read the module list once: piping php -m into grep -q can fail with SIGPIPE under pipefail.
php_mods="$(php -m)"
for ext in pdo_mysql mbstring openssl tokenizer xml ctype fileinfo dom zip; do
  grep -qix "$ext" <<< "$php_mods" || die "PHP extension '$ext' is missing for $(command -v php) (PHP $(php -r 'echo PHP_VERSION;'))."
done

# ---- 2. Code: clone on the first run, fast-forward pull afterwards ----
INSTALLED=0
if [ -d .git ]; then
  [ -f .env ] && [ -f vendor/autoload.php ] && INSTALLED=1
  if [ "$INSTALLED" -eq 1 ]; then
    say "Maintenance mode on"
    php artisan down --retry=15 >/dev/null 2>&1 || true
    trap 'php artisan up >/dev/null 2>&1 || true' EXIT
  fi
  say "Updating code"
  git pull --ff-only || die "git pull failed. Files were changed on the server; run 'git status' to see them."
else
  others="$(ls -A | grep -vx 'index.php' || true)"
  [ -z "$others" ] || die "The folder is not empty and is not a POS checkout:
$others"
  rm -f index.php   # the control panel's placeholder page
  say "Downloading POS from $REPO"
  git clone --quiet "$REPO" .
fi

# ---- 3. PHP packages ----
if ! command -v composer >/dev/null; then
  say "Installing Composer (user-local)"
  curl -fsSL https://getcomposer.org/download/latest-stable/composer.phar -o "$TOOLS/composer"
  chmod +x "$TOOLS/composer"
fi
say "Installing PHP packages"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet

# ---- 4. CSS/JS build (installs a private copy of Node.js if the server has none) ----
node_ok() { command -v npm >/dev/null && [ "$(node -p 'process.versions.node.split(".")[0]' 2>/dev/null || echo 0)" -ge 18 ]; }
if ! node_ok; then
  case "$(uname -m)" in x86_64) na=x64 ;; aarch64|arm64) na=arm64 ;; *) die "Unsupported CPU $(uname -m) for Node.js." ;; esac
  base="https://nodejs.org/dist/latest-v22.x"
  sums="$(curl -fsSL "$base/SHASUMS256.txt")"
  file="$(printf '%s\n' "$sums" | awk -v s="-linux-$na.tar.gz" '!f && $2 ~ s"$" {print $2; f=1}')"
  [ -n "$file" ] || die "Could not find a Node.js download."
  say "Installing Node.js ($file, user-local)"
  curl -fsSL "$base/$file" -o "$TOOLS/node.tgz"
  echo "$(printf '%s\n' "$sums" | awk -v f="$file" '$2==f {print $1}')  $TOOLS/node.tgz" | sha256sum -c --quiet - || die "Node.js download failed its checksum."
  rm -rf "$TOOLS/node" && mkdir -p "$TOOLS/node"
  tar -xzf "$TOOLS/node.tgz" -C "$TOOLS/node" --strip-components=1 && rm -f "$TOOLS/node.tgz"
fi
say "Building CSS/JS"
npm ci --no-audit --no-fund --loglevel=error
npm run build --silent >/dev/null

# ---- 5. First run: create .env ----
FIRST=0
if [ ! -f .env ]; then
  FIRST=1
  first_install_questions
  POS_URL="${POS_URL:-https://$(basename "$APP_DIR")}"
  ADMIN_PATH="cp-$(php -r 'echo bin2hex(random_bytes(6));')"
  ADMIN_PASSWORD="$(rand 16)"
  cp .env.production.example .env
  chmod 600 .env
  set_env APP_URL "$POS_URL"
  set_env DB_DATABASE "$DB_DATABASE"
  set_env DB_USERNAME "$DB_USERNAME"
  set_env DB_PASSWORD "$DB_PASSWORD"
  set_env ADMIN_PATH "$ADMIN_PATH"
  set_env ADMIN_EMAIL "$ADMIN_EMAIL"
  set_env ADMIN_PASSWORD "$ADMIN_PASSWORD"
  php artisan key:generate --force --no-interaction >/dev/null
fi
grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force --no-interaction >/dev/null

# ---- 6. Database, caches, permissions ----
# File caches only: the database cache table may not exist yet on a fresh install.
php artisan config:clear >/dev/null && php artisan route:clear >/dev/null && php artisan view:clear >/dev/null
say "Updating the database"
php artisan migrate --force --no-interaction || die "Database step failed. Check DB_DATABASE / DB_USERNAME / DB_PASSWORD in $APP_DIR/.env, then run this command again."
php artisan db:seed --force --no-interaction
say "Caching config, routes and views"
php artisan optimize >/dev/null
chmod -R ug+rwX storage bootstrap/cache

if [ "$INSTALLED" -eq 1 ]; then php artisan up >/dev/null; trap - EXIT; say "Maintenance mode off"; fi

# ---- 7. Optional client demo logins ----
if [ "$DEMO" -eq 1 ]; then
  say "Client demo logins"
  php artisan pos:demo --no-ansi
fi

# ---- 8. Check the live site ----
url="$(grep '^APP_URL=' .env | cut -d= -f2- | tr -d "'\"")"
apath="$(grep '^ADMIN_PATH=' .env | cut -d= -f2- | tr -d "'\"")"
# Ask this server's own web server for the site, so the check works before DNS
# points here and while the certificate is still self-signed.
host="${url#*://}"; host="${host%%/*}"
local_get() { # $1 = path; prints the HTTP status
  curl -sk -o /dev/null -w '%{http_code}' --max-time 15 \
    --resolve "$host:443:127.0.0.1" --resolve "$host:80:127.0.0.1" "$url$1" || true
}
code="$(local_get /login)"
envcode="$(local_get /.env)"
dnscode="$(curl -s -o /dev/null -w '%{http_code}' --max-time 15 "$url/login" || true)"
echo
if [ "$envcode" = "200" ]; then
  warn "DANGER: $url/.env is readable by anyone. Control panel → Site → Settings → Root Directory must be: $(basename "$APP_DIR")/public — change it now, then run this command again."
fi
if [ "$code" = "200" ]; then
  say "This server answers $url/login"
else
  warn "This server returned $code for $url/login. Set the site's Root Directory to: $(basename "$APP_DIR")/public (control panel → Site → Settings), then run this command again."
fi
if [ "$dnscode" = "000" ]; then
  warn "$host is not reachable from the internet yet. Add a DNS A record for it pointing at this server's IP ($(curl -s4 --max-time 10 ifconfig.me || echo 'run: curl -4 ifconfig.me')), then issue the Let's Encrypt certificate (control panel → SSL/TLS)."
elif [ "$dnscode" = "200" ]; then
  say "Live: $url/login is up"
fi

if [ "$FIRST" -eq 1 ]; then
  cat <<EOF

=====================================================
 POS is installed. Keep these details private.
   Sign in:      $url/login
   Admin panel:  $url/$apath   (opens after sign-in)
   Email:        $ADMIN_EMAIL
   Password:     $ADMIN_PASSWORD
 Change the password after the first sign-in (top right → My password).
=====================================================
EOF
fi
say "Done. Run the same command again to deploy future updates."
