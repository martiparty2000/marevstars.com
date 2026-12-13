#!/usr/bin/env bash
set -euo pipefail

if [[ "${EUID}" -ne 0 ]]; then
  echo "Please run as root (e.g. sudo bash $0)" >&2
  exit 1
fi

REPO_DIR="/opt/marevstars"
WP_DIR="/var/www/marevstars_wp"
ENV_FILE="${REPO_DIR}/.env"
DB_CREDS_FILE="/root/.marevstars_wp_db"
NGINX_BACKUP_DIR="/root/marevstars_django_nginx.bak"

echo "==> 1. Backing up existing Nginx config and stopping Django service (files kept intact)..."
mkdir -p "${NGINX_BACKUP_DIR}"
cp -a /etc/nginx/sites-enabled/* "${NGINX_BACKUP_DIR}/" 2>/dev/null || true

# Detect existing Cloudflare Origin SSL cert paths before replacing site config
SSL_CERT=$(grep -RhoE 'ssl_certificate\s+[^;]+' /etc/nginx/sites-enabled/ 2>/dev/null | awk '{print $2}' | head -n1 || true)
SSL_KEY=$(grep -RhoE 'ssl_certificate_key\s+[^;]+' /etc/nginx/sites-enabled/ 2>/dev/null | awk '{print $2}' | head -n1 || true)
SSL_CERT="${SSL_CERT:-/etc/ssl/cloudflare/marevstars.pem}"
SSL_KEY="${SSL_KEY:-/etc/ssl/cloudflare/marevstars.key}"

if [[ ! -f "${SSL_CERT}" || ! -f "${SSL_KEY}" ]]; then
  echo "ERROR: SSL certificate not found at ${SSL_CERT} / ${SSL_KEY}" >&2
  exit 1
fi

systemctl disable --now marevstars 2>/dev/null || true

echo "==> 2. Installing MariaDB, PHP-FPM, PHP extensions, and tools..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y \
  mariadb-server \
  php-fpm php-mysql php-curl php-gd php-mbstring php-xml php-zip php-intl php-imagick \
  unzip curl openssl

systemctl enable --now mariadb

PHP_SOCK=$(ls /run/php/php*-fpm.sock 2>/dev/null | head -n1 || true)
PHP_FPM_SERVICE=$(systemctl list-units --type=service --all 'php*-fpm*' --no-legend | awk '{print $1}' | head -n1 || true)
for conf_dir in /etc/php/*/fpm/conf.d; do
  if [[ -d "${conf_dir}" ]]; then
    cat > "${conf_dir}/99-marevstars.ini" <<'EOF'
upload_max_filesize = 64M
post_max_size = 64M
memory_limit = 256M
max_execution_time = 120
EOF
  fi
done
if [[ -n "${PHP_FPM_SERVICE}" ]]; then
  systemctl enable --now "${PHP_FPM_SERVICE}"
  systemctl restart "${PHP_FPM_SERVICE}"
fi
PHP_SOCK=$(ls /run/php/php*-fpm.sock 2>/dev/null | head -n1 || true)
if [[ -z "${PHP_SOCK}" ]]; then
  echo "ERROR: Could not locate PHP-FPM socket under /run/php/" >&2
  exit 1
fi

echo "==> 3. Creating MariaDB database and user..."
if [[ -f "${DB_CREDS_FILE}" ]]; then
  source "${DB_CREDS_FILE}"
else
  WP_DB_NAME="marevstars_wp"
  WP_DB_USER="marev_wp"
  WP_DB_PASS="$(openssl rand -hex 20)"
  cat > "${DB_CREDS_FILE}" <<EOF
WP_DB_NAME="${WP_DB_NAME}"
WP_DB_USER="${WP_DB_USER}"
WP_DB_PASS="${WP_DB_PASS}"
EOF
  chmod 600 "${DB_CREDS_FILE}"
fi

mariadb <<EOF
CREATE DATABASE IF NOT EXISTS \`${WP_DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${WP_DB_USER}'@'localhost' IDENTIFIED BY '${WP_DB_PASS}';
ALTER USER '${WP_DB_USER}'@'localhost' IDENTIFIED BY '${WP_DB_PASS}';
GRANT ALL PRIVILEGES ON \`${WP_DB_NAME}\`.* TO '${WP_DB_USER}'@'localhost';
FLUSH PRIVILEGES;
EOF

echo "==> 4. Installing WP-CLI and WordPress core..."
if ! command -v wp >/dev/null 2>&1; then
  curl -fsSL https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar -o /usr/local/bin/wp
  chmod +x /usr/local/bin/wp
fi

mkdir -p "${WP_DIR}"
if [[ ! -f "${WP_DIR}/wp-includes/version.php" ]]; then
  wp core download --path="${WP_DIR}" --allow-root
fi

if [[ ! -f "${WP_DIR}/wp-config.php" ]]; then
  wp config create \
    --path="${WP_DIR}" \
    --dbname="${WP_DB_NAME}" \
    --dbuser="${WP_DB_USER}" \
    --dbpass="${WP_DB_PASS}" \
    --dbhost="localhost" \
    --allow-root
fi

echo "==> 5. Loading /opt/marevstars/.env and installing WordPress..."
if [[ ! -f "${ENV_FILE}" ]]; then
  echo "ERROR: ${ENV_FILE} not found." >&2
  exit 1
fi
set -a
source "${ENV_FILE}"
set +a

ADMIN_EMAIL="${INITIAL_ADMIN_EMAIL:-support@marevstars.com}"
ADMIN_PASS="${INITIAL_ADMIN_PASSWORD:-}"
if [[ -z "${ADMIN_PASS}" ]]; then
  ADMIN_PASS="$(openssl rand -base64 18)"
  echo "WARN: INITIAL_ADMIN_PASSWORD missing in .env; generated password for admin user."
fi

if ! wp core is-installed --path="${WP_DIR}" --allow-root 2>/dev/null; then
  wp core install \
    --path="${WP_DIR}" \
    --url="https://marevstars.com" \
    --title="ФК Марев Старс" \
    --admin_user="marevadmin" \
    --admin_password="${ADMIN_PASS}" \
    --admin_email="${ADMIN_EMAIL}" \
    --skip-email \
    --allow-root
fi

echo "==> 6. Installing Marev Stars theme, images, and plugins..."
THEME_SRC="${REPO_DIR}/deploy_helpers/wordpress/themes/marevstars"
THEME_DST="${WP_DIR}/wp-content/themes/marevstars"
rm -rf "${THEME_DST}"
cp -a "${THEME_SRC}" "${THEME_DST}"
mkdir -p "${THEME_DST}/assets"
cp -f "${REPO_DIR}"/team/static/images/* "${THEME_DST}/assets/"

wp theme activate marevstars --path="${WP_DIR}" --allow-root

wp language core install bg_BG --path="${WP_DIR}" --allow-root || true
wp site switch-language bg_BG --path="${WP_DIR}" --allow-root || true

PLUGINS=(
  woocommerce
  mypos-virtual-for-woocommerce
  polylang
  wp-mail-smtp
  simple-cloudflare-turnstile
  two-factor
  updraftplus
  wordfence
)

for slug in "${PLUGINS[@]}"; do
  wp plugin install "${slug}" --activate --path="${WP_DIR}" --allow-root
done

echo "==> 7. Configuring WP Mail SMTP + Support Webhook & seeding site..."
if [[ -n "${SUPPORT_WEBHOOK_SECRET:-}" ]]; then
  wp config set SUPPORT_WEBHOOK_SECRET "${SUPPORT_WEBHOOK_SECRET}" --path="${WP_DIR}" --allow-root
fi
SMTP_FROM="${DEFAULT_FROM_EMAIL:-support@marevstars.com}"
SMTP_FROM="${SMTP_FROM##*<}"
SMTP_FROM="${SMTP_FROM%%>*}"
if [[ -n "${EMAIL_HOST:-}" && -n "${EMAIL_HOST_PASSWORD:-}" ]]; then
  SMTP_PORT="${EMAIL_PORT:-587}"
  SMTP_SSL="tls"
  [[ "${SMTP_PORT}" == "465" ]] && SMTP_SSL="ssl"
  wp config set WPMS_ON true --raw --path="${WP_DIR}" --allow-root
  wp config set WPMS_MAILER "smtp" --path="${WP_DIR}" --allow-root
  wp config set WPMS_SMTP_HOST "${EMAIL_HOST}" --path="${WP_DIR}" --allow-root
  wp config set WPMS_SMTP_PORT "${SMTP_PORT}" --raw --path="${WP_DIR}" --allow-root
  wp config set WPMS_SSL "${SMTP_SSL}" --path="${WP_DIR}" --allow-root
  wp config set WPMS_SMTP_AUTH true --raw --path="${WP_DIR}" --allow-root
  wp config set WPMS_SMTP_AUTOTLS true --raw --path="${WP_DIR}" --allow-root
  wp config set WPMS_SMTP_USER "${EMAIL_HOST_USER:-resend}" --path="${WP_DIR}" --allow-root
  wp config set WPMS_SMTP_PASS "${EMAIL_HOST_PASSWORD}" --path="${WP_DIR}" --allow-root
  wp config set WPMS_MAIL_FROM "${SMTP_FROM}" --path="${WP_DIR}" --allow-root
  wp config set WPMS_MAIL_FROM_NAME "Marev Stars FC" --path="${WP_DIR}" --allow-root
  wp config set WPMS_MAIL_FROM_FORCE true --raw --path="${WP_DIR}" --allow-root
  wp config set WPMS_MAIL_FROM_NAME_FORCE true --raw --path="${WP_DIR}" --allow-root
fi
wp eval-file "${REPO_DIR}/deploy_helpers/wordpress/seed_marevstars_wp.php" --path="${WP_DIR}" --allow-root

chown -R www-data:www-data "${WP_DIR}"

echo "==> 8. Configuring Nginx for WordPress + Cloudflare Origin SSL..."
cat > /etc/nginx/sites-available/marevstars_wp <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name marevstars.com www.marevstars.com;
    return 301 https://\$host\$request_uri;
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name marevstars.com www.marevstars.com;

    ssl_certificate     ${SSL_CERT};
    ssl_certificate_key ${SSL_KEY};

    root ${WP_DIR};
    index index.php index.html;
    client_max_body_size 64M;

    location / {
        try_files \$uri \$uri/ /index.php?\$args;
    }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:${PHP_SOCK};
    }

    location ~* ^/(wp-config\.php|readme\.html|license\.txt) {
        deny all;
    }

    location ~ /\. {
        deny all;
    }
}
EOF

find /etc/nginx/sites-enabled/ -maxdepth 1 -type l ! -name 'marevstars_wp' -delete
ln -sf /etc/nginx/sites-available/marevstars_wp /etc/nginx/sites-enabled/marevstars_wp

nginx -t
systemctl reload nginx

wp rewrite flush --hard --path="${WP_DIR}" --allow-root

echo "==> 9. Local HTTPS verification check:"
curl -skI https://127.0.0.1/ -H "Host: marevstars.com" | head -n 5

echo ""
echo "DONE! WordPress + WooCommerce + myPOS Checkout plugin installed."
echo "Admin URL: https://marevstars.com/wp-admin/"
echo "Admin Username: marevadmin (Email: ${ADMIN_EMAIL}, Password: your INITIAL_ADMIN_PASSWORD)"
echo "DB credentials saved securely in ${DB_CREDS_FILE}"
