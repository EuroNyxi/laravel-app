#!/usr/bin/env bash
#
# EuroNyxi installer for a fresh Debian 12/13 server (run as root).
#
#   ./install.sh --domain bot.example.com [--email you@example.com]
#
# The script is idempotent: re-running it updates an existing installation
# (git pull, dependencies, migrations, assets, caches) without touching the
# .env file, the database or installed skills.

set -euo pipefail

die() { echo "ERROR: $*" >&2; exit 1; }
log()  { echo "==> $*"; }

APP_DIR="${APP_DIR:-/var/www/euronyxi}"
REPO="https://github.com/EuroNyxi/laravel-app.git"
DOMAIN=""
EMAIL=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --domain) DOMAIN="${2:-}"; shift 2 ;;
    --email)  EMAIL="${2:-}"; shift 2 ;;
    -h|--help) sed -n '2,9p' "$0"; exit 0 ;;
    *) die "unknown option: $1 (use --domain and optional --email)" ;;
  esac
done

[[ -n "$DOMAIN" ]] || die "--domain is required, e.g. --domain bot.example.com"
[[ "$(id -u)" -eq 0 ]] || die "please run as root"
export COMPOSER_ALLOW_SUPERUSER=1
export DEBIAN_FRONTEND=noninteractive

# --- detect the Debian release and the PHP version it ships ----------------
. /etc/os-release
case "${VERSION_CODENAME:-}" in
  trixie)  PHP="8.4" ;;
  bookworm) PHP="8.3" ;;
  *) die "unsupported Debian release \"${PRETTY_NAME:-unknown}\" - use Debian 12 or 13" ;;
esac

# Debian 13 (trixie) splits the docker CLI into a separate docker-cli
# package; docker.io only ships the daemon there.
if [[ "${VERSION_CODENAME:-}" == "trixie" ]]; then
  DOCKER_PACKAGES="docker.io docker-cli"
else
  DOCKER_PACKAGES="docker.io"
fi
log "Detected Debian \"${PRETTY_NAME:-}\" -> PHP ${PHP}"

# --- third-party packages only where Debian is too old ---------------------
if [[ "$PHP" == "8.3" ]]; then
  # Bookworm ships PHP 8.2 (too old) and Node 18 (too old).
  log "Adding sury.org (PHP 8.3) and nodesource (Node 20) for Debian 12"
  apt-get install -y curl gnupg
  curl -fsSL -o /usr/share/keyrings/deb.sury.org-php.gpg https://packages.sury.org/php/apt.gpg
  echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ bookworm main" \
    > /etc/apt/sources.list.d/php.list
  curl -fsSL https://deb.nodesource.com/setup_20.x | bash -
fi

log "Installing system packages (nginx, PHP, Node, Docker, certbot, ufw)"
apt-get update
apt-get install -y nginx git curl unzip sqlite3 composer nodejs npm ufw \
  ${DOCKER_PACKAGES} certbot python3-certbot-nginx \
  "php${PHP}-fpm" "php${PHP}-cli" "php${PHP}-mbstring" "php${PHP}-xml" \
  "php${PHP}-curl" "php${PHP}-sqlite3" "php${PHP}-zip" "php${PHP}-intl" "php${PHP}-bcmath"

# --- application code -------------------------------------------------------
if [[ ! -d "$APP_DIR/.git" ]]; then
  log "Cloning EuroNyxi into ${APP_DIR}"
  git clone "$REPO" "$APP_DIR"
else
  log "Updating existing installation in ${APP_DIR}"
  git -C "$APP_DIR" fetch origin main
  git -C "$APP_DIR" reset --hard origin/main
fi

cd "$APP_DIR"

log "Installing PHP dependencies"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress

# --- configuration (a fresh .env is only created when none exists) ----------
if [[ ! -f .env ]]; then
  log "Creating a production .env"
  cp .env.example .env
  sed -i \
    -e "s|^APP_NAME=.*|APP_NAME=EuroNyxi|" \
    -e "s|^APP_ENV=.*|APP_ENV=production|" \
    -e "s|^APP_DEBUG=.*|APP_DEBUG=false|" \
    -e "s|^APP_URL=.*|APP_URL=https://${DOMAIN}|" \
    -e "s|^LOG_LEVEL=.*|LOG_LEVEL=warning|" \
    .env
fi

if ! grep -q "^APP_KEY=base64:" .env; then
  log "Generating the application key"
  php artisan key:generate --force -n
fi

# --- docker sandbox ----------------------------------------------------------
# All agent shell commands run inside ephemeral Docker containers, so Docker
# is a hard requirement. The web server user needs docker group membership
# (equivalent to root for the www-data process, see docs/sandbox.md).
log "Setting up Docker for the sandboxed shell"
systemctl enable --now docker > /dev/null 2>&1 || die "the docker daemon is not running"
if ! id -nG www-data | grep -qw docker; then
  usermod -aG docker www-data
  log "Added www-data to the docker group"
fi
SANDBOX_IMAGE="$(grep -E '^SANDBOX_IMAGE=' .env | cut -d= -f2-)"
[[ -z "${SANDBOX_IMAGE}" ]] && SANDBOX_IMAGE="alpine:3.21"
log "Pre-pulling the sandbox image (${SANDBOX_IMAGE})"
docker pull "${SANDBOX_IMAGE}" > /dev/null \
  || log "WARNING: could not pre-pull ${SANDBOX_IMAGE}, the first shell call will be slower"
if grep -q '^SANDBOX_ENABLED=' .env; then
  sed -i 's/^SANDBOX_ENABLED=.*/SANDBOX_ENABLED=true/' .env
else
  echo 'SANDBOX_ENABLED=true' >> .env
fi
log "Sandboxed shell enabled (SANDBOX_ENABLED=true)"

[[ -f database/database.sqlite ]] || touch database/database.sqlite

log "Running database migrations"
php artisan migrate --force -n

log "Building frontend assets"
npm ci --no-audit --no-fund
npm run build

log "Warming caches"
php artisan optimize

mkdir -p skills
log "Setting permissions for the web server user"
chown -R www-data:www-data storage bootstrap/cache database skills

# --- nginx -------------------------------------------------------------------
log "Writing the nginx vhost"
cat > /etc/nginx/sites-available/euronyxi <<EOF
server {
    listen 80;
    server_name ${DOMAIN};
    root ${APP_DIR}/public;
    index index.php;
    charset utf-8;
    client_max_body_size 12M;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \\.php\$ {
        fastcgi_pass unix:/run/php/php${PHP}-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
        # Livewire chat streaming needs unbuffered responses.
        fastcgi_buffering off;
    }

    location ~ /\\.(?!well-known).* {
        deny all;
    }
}
EOF

ln -sf /etc/nginx/sites-available/euronyxi /etc/nginx/sites-enabled/euronyxi
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl reload nginx

# --- firewall ----------------------------------------------------------------
log "Configuring ufw (22, 80, 443)"
ufw allow 22/tcp > /dev/null
ufw allow 80/tcp > /dev/null
ufw allow 443/tcp > /dev/null
ufw --force enable > /dev/null

# --- TLS ---------------------------------------------------------------------
if [[ ! -d "/etc/letsencrypt/live/${DOMAIN}" ]]; then
  log "Requesting a Let's Encrypt certificate for ${DOMAIN}"
  if [[ -n "$EMAIL" ]]; then
    certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos --redirect --email "$EMAIL"
  else
    certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos --redirect \
      --register-unsafely-without-email
  fi
else
  log "TLS certificate already present - reinstalling it into the nginx vhost"
  certbot --nginx -d "$DOMAIN" --non-interactive --keep-until-expiring
fi

systemctl enable --now nginx "php${PHP}-fpm" > /dev/null 2>&1 || true
systemctl restart "php${PHP}-fpm"

log "Health check"
curl -sf -o /dev/null "https://${DOMAIN}/" || log "WARNING: https://${DOMAIN}/ did not answer yet - check DNS and nginx"

echo
echo "EuroNyxi is installed: https://${DOMAIN}"
echo "Next steps:"
echo "  1. Open https://${DOMAIN} and register your account."
echo "  2. Finish the onboarding (provider, API key, model)."
echo "  3. Re-run this script any time to update the installation."
echo "Documentation: docs/deployment.md"
