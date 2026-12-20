#!/usr/bin/env bash
set -euo pipefail

REPO_DIR="/opt/marevstars"
WP_DIR="/var/www/marevstars_wp"
ENV_FILE="${REPO_DIR}/.env"
THEME_SRC="${REPO_DIR}/deploy_helpers/wordpress/themes/marevstars"
THEME_DST="${WP_DIR}/wp-content/themes/marevstars"

echo "==> 1. Syncing theme files, club images (including dark og-logo.png), WooCommerce overrides & Admin Portal..."
mkdir -p "${THEME_DST}" "${THEME_DST}/assets" "${THEME_DST}/template-parts" "${THEME_DST}/woocommerce/myaccount" "${THEME_DST}/woocommerce/emails" "${THEME_DST}/inc"
cp -rf "${THEME_SRC}/"* "${THEME_DST}/"
if [[ -d "${REPO_DIR}/team/static/images" ]]; then
  cp -f "${REPO_DIR}/team/static/images/"* "${THEME_DST}/assets/"
  if grep -q "define('MS_CHRISTMAS_LOGO', true)" "${THEME_DST}/functions.php"; then
    cp -f "${THEME_DST}/assets/favicon-xmas.ico" "${WP_DIR}/favicon.ico"
  else
    cp -f "${THEME_DST}/assets/favicon-std.ico" "${WP_DIR}/favicon.ico"
  fi
fi

echo "==> 1b. Checking PHP syntax on synced theme files..."
find "${THEME_DST}" -name "*.php" -print0 | xargs -0 -n1 php -l >/dev/null

echo "==> 2. Reading /opt/marevstars/.env safely and configuring WP Mail SMTP + Support Webhook..."
if [[ -f "${ENV_FILE}" ]]; then
  set -a
  # Strip any Windows CR before sourcing
  source <(tr -d '\r' < "${ENV_FILE}")
  set +a
fi

echo "    SUPPORT_WEBHOOK_SECRET_SET=$([ -n "${SUPPORT_WEBHOOK_SECRET:-}" ] && echo YES || echo NO)"

if [[ -n "${SUPPORT_WEBHOOK_SECRET:-}" ]]; then
  wp config set SUPPORT_WEBHOOK_SECRET "${SUPPORT_WEBHOOK_SECRET}" --path="${WP_DIR}" --allow-root
fi
if [[ -n "${FB_PAGE_ID:-}" ]]; then
  wp config set MS_FB_PAGE_ID "${FB_PAGE_ID}" --path="${WP_DIR}" --allow-root
fi
if [[ -n "${FB_PAGE_TOKEN:-}" ]]; then
  wp config set MS_FB_PAGE_TOKEN "${FB_PAGE_TOKEN}" --path="${WP_DIR}" --allow-root
fi
if [[ -n "${FB_FEED_RSS_URL:-}" ]]; then
  wp config set MS_FB_RSS_URL "${FB_FEED_RSS_URL}" --path="${WP_DIR}" --allow-root
fi

echo "    EMAIL_HOST=${EMAIL_HOST:-<EMPTY>}"
echo "    EMAIL_PORT=${EMAIL_PORT:-<EMPTY>}"
echo "    EMAIL_HOST_USER=${EMAIL_HOST_USER:-<EMPTY>}"
echo "    EMAIL_HOST_PASSWORD_SET=$([ -n "${EMAIL_HOST_PASSWORD:-}" ] && echo YES || echo NO)"
echo "    TURNSTILE_SITEKEY_SET=$([ -n "${TURNSTILE_SITEKEY:-}" ] && echo YES || echo NO)"
echo "    TURNSTILE_SECRET_SET=$([ -n "${TURNSTILE_SECRET:-}" ] && echo YES || echo NO)"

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
  wp config set WPMS_MAIL_FROM "support@marevstars.com" --path="${WP_DIR}" --allow-root
  wp config set WPMS_MAIL_FROM_NAME "Marev Stars FC" --path="${WP_DIR}" --allow-root
  wp config set WPMS_MAIL_FROM_FORCE true --raw --path="${WP_DIR}" --allow-root
  wp config set WPMS_MAIL_FROM_NAME_FORCE true --raw --path="${WP_DIR}" --allow-root
fi

wp plugin is-active wp-mail-smtp --path="${WP_DIR}" --allow-root || wp plugin install wp-mail-smtp --activate --path="${WP_DIR}" --allow-root
wp plugin is-active two-factor --path="${WP_DIR}" --allow-root && wp plugin deactivate two-factor --path="${WP_DIR}" --allow-root || true
wp plugin is-active simple-cloudflare-turnstile --path="${WP_DIR}" --allow-root || wp plugin install simple-cloudflare-turnstile --activate --path="${WP_DIR}" --allow-root
wp plugin is-active nashenski-commerce --path="${WP_DIR}" --allow-root || wp plugin install nashenski-commerce --activate --path="${WP_DIR}" --allow-root || true
echo "    PHP=$(php -r 'echo PHP_VERSION;') XMLWriter=$(php -r 'echo class_exists("XMLWriter") ? "YES" : "NO";')"

echo "==> 3. Running seed & fixing file permissions..."
wp eval-file "${REPO_DIR}/deploy_helpers/wordpress/seed_marevstars_wp.php" --path="${WP_DIR}" --allow-root
chown -R www-data:www-data "${WP_DIR}"

echo "==> 4. Securing Nginx WooCommerce uploads, static cache headers & system WP-Cron..."
NGINX_SITE="/etc/nginx/sites-available/marevstars_wp"
if [[ -f "${NGINX_SITE}" ]] && ( ! grep -q "woocommerce_uploads" "${NGINX_SITE}" || ! grep -q "support.marevstars.com" "${NGINX_SITE}" ); then
  cp -a "${NGINX_SITE}" "${NGINX_SITE}.bak.$(date +%s)"
  python3 - "${NGINX_SITE}" <<'PY'
import sys, pathlib
p = pathlib.Path(sys.argv[1])
txt = p.read_text()
snippet = r"""
    # Block direct web access to WooCommerce downloadable uploads & private Nashenski PDF/XML exports
    location ~* ^/wp-content/uploads/(woocommerce_uploads|nashenski[^/]*)/ {
        return 403;
    }

    # Static asset browser caching (without caching dynamic HTML/WooCommerce sessions)
    location ~* \.(css|js|png|jpg|jpeg|gif|webp|svg|ico|woff2?)$ {
        expires 30d;
        add_header Cache-Control "public, max-age=2592000";
        try_files $uri =404;
    }
"""
if "woocommerce_uploads" not in txt and "location ~ /\\." in txt:
    txt = txt.replace("    location ~ /\\.", snippet + "\n    location ~ /\\.", 1)
if "support.marevstars.com" not in txt:
    txt = txt.replace("server_name marevstars.com www.marevstars.com;", "server_name marevstars.com www.marevstars.com support.marevstars.com;")
p.write_text(txt)
PY
  if nginx -t; then
    systemctl reload nginx
    echo "    Nginx hardened & reloaded."
  else
    cp -a "$(ls -t ${NGINX_SITE}.bak.* | head -n1)" "${NGINX_SITE}"
    echo "    WARN: nginx -t failed; restored backup Nginx config."
  fi
fi

# System WP-Cron every 5 min so Action Scheduler (WooCommerce & Nashenski N-18) never falls behind
cat > /etc/cron.d/marevstars-wp-cron <<EOF
*/5 * * * * root /usr/local/bin/wp cron event run --due-now --path=${WP_DIR} --allow-root >/dev/null 2>&1
EOF
chmod 644 /etc/cron.d/marevstars-wp-cron

echo "==> 5. Restarting PHP-FPM so wp-config.php opcache refreshes immediately..."
PHP_FPM_SERVICE=$(systemctl list-units --type=service --all 'php*-fpm*' --no-legend | awk '{print $1}' | head -n1 || true)
if [[ -n "${PHP_FPM_SERVICE}" ]]; then
  systemctl restart "${PHP_FPM_SERVICE}"
fi

echo "==> 6. Site Health Plugin/Theme Hygiene Check (inactive items you can safely clean in WP Admin):"
wp plugin list --status=inactive --fields=name,version --path="${WP_DIR}" --allow-root || true
wp theme list --status=inactive --fields=name,version --path="${WP_DIR}" --allow-root || true

echo "==> 7. Smoke-testing Admin Portal shortcode..."
wp eval 'wp_set_current_user(1); $out = do_shortcode("[marevstars_admin_portal]"); echo "admin_portal_chars=" . strlen($out) . PHP_EOL;' --path="${WP_DIR}" --allow-root
echo "    Staff Admin Portal: https://marevstars.com/admin-portal/"
echo "    Inbound Email Webhook: https://marevstars.com/support/inbound-email/"
