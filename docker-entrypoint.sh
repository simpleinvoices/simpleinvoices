#!/bin/sh
set -e

# Short names for the database settings, as used in the install guide. SI_* names win if both are set.
if [ -n "${DB_ENGINE:-}" ] && [ -z "${SI_DATABASE_ADAPTER:-}" ]; then
  case "$DB_ENGINE" in
    sqlite)            SI_DATABASE_ADAPTER=pdo_sqlite ;;
    mysql|mariadb)     SI_DATABASE_ADAPTER=pdo_mysql;  DB_PORT="${DB_PORT:-3306}" ;;
    pgsql|postgres|postgresql) SI_DATABASE_ADAPTER=pdo_pgsql; DB_PORT="${DB_PORT:-5432}" ;;
    *) echo "Entrypoint: DB_ENGINE must be sqlite, mysql, mariadb or pgsql, not '$DB_ENGINE'." >&2; exit 1 ;;
  esac
  export SI_DATABASE_ADAPTER
fi
for _name in HOST PORT NAME USER PASSWORD; do
  eval "_short=\${DB_$_name:-}; _long=\${SI_DB_$_name:-}"
  if [ -n "$_short" ] && [ -z "$_long" ]; then
    export "SI_DB_$_name=$_short"
  fi
done

# Optional override (set in .env / compose): SI_PHP_FPM_MAX_CHILDREN=30
# Applied before php-fpm starts; must be a positive integer.
case "${SI_PHP_FPM_MAX_CHILDREN:-}" in
  ''|*[!0-9]*) ;;
  0) ;;
  *)
    sed -iE "s/^pm\\.max_children = .*/pm.max_children = ${SI_PHP_FPM_MAX_CHILDREN}/" \
      /usr/local/etc/php-fpm.d/www.conf
    ;;
esac

# Start PHP-FPM early so it's ready while we do config/DB wait
php-fpm &

# Ensure tmp and subdirs exist and are writable (Alpine: www-data from php-fpm image)
mkdir -p /var/www/html/tmp/cache /var/www/html/tmp/log /var/www/html/tmp/database_backups
chown -R www-data:www-data /var/www/html/tmp
chmod -R 775 /var/www/html/tmp

# For SQLite: ensure the database directory exists and is writable by the web server
if [ "${SI_DATABASE_ADAPTER:-pdo_mysql}" = "pdo_sqlite" ]; then
  mkdir -p /var/www/html/databases/sqlite
  chown -R www-data:www-data /var/www/html/databases/sqlite
  chmod 775 /var/www/html/databases/sqlite
fi

# When running in Docker Compose (or --env-file), override DB config so the app connects to the db.
# SQLite has no network host; skip the host-resolution wait for it.
if [ -n "${SI_DB_HOST}" ] && [ "${SI_DATABASE_ADAPTER:-pdo_mysql}" != "pdo_sqlite" ]; then
  # Single PHP process that waits for host resolution (avoids 30x php invocations)
  _port="${SI_DB_PORT:-3306}"
  _max="${SI_DB_WAIT_MAX:-90}"
  export SI_DB_WAIT_MAX="$_max"
  if ! php -r "
    \$h = getenv('SI_DB_HOST');
    if (!\$h) exit(1);
    \$max = (int) (getenv('SI_DB_WAIT_MAX') ?: 90);
    \$is_ip = filter_var(\$h, FILTER_VALIDATE_IP) !== false;
    for (\$n = 0; \$n < \$max; \$n++) {
      if (\$is_ip) exit(0);
      if (gethostbyname(\$h) !== \$h) exit(0);
      if (\$n < \$max - 1) sleep(1);
    }
    exit(1);
  " 2>/dev/null; then
    echo "Entrypoint: could not resolve host '${SI_DB_HOST}' after ${_max}s. Ensure the app container is on the same Docker network as the db service (e.g. docker compose up)." >&2
    exit 1
  fi
fi

cp -f /var/www/html/config/config.php /var/www/html/config/custom.config.php
php -r '
  $path = "/var/www/html/config/custom.config.php";
  $content = file_get_contents($path);
  if ($content === false) {
      fwrite(STDERR, "Entrypoint: unable to read custom.config.php template.\n");
      exit(1);
  }

  $map = [
      "SI_DATABASE_ADAPTER" => "database.adapter",
      "SI_DATABASE_UTF8" => "database.utf8",
      "SI_DB_HOST" => "database.params.host",
      "SI_DB_USER" => "database.params.username",
      "SI_DB_PASSWORD" => "database.params.password",
      "SI_DB_NAME" => "database.params.dbname",
      "SI_DB_PORT" => "database.params.port",
      "SI_AUTHENTICATION_ENABLED" => "authentication.enabled",
      "SI_AUTHENTICATION_ALLOW_PUBLIC_DOMAIN_REGISTRATION" => "authentication.allow_public_domain_registration",
      "SI_AUTHENTICATION_HTTP" => "authentication.http",
      "SI_EMAIL_HOST" => "email.host",
      "SI_EMAIL_SMTP_AUTH" => "email.smtp_auth",
      "SI_EMAIL_USERNAME" => "email.username",
      "SI_EMAIL_PASSWORD" => "email.password",
      "SI_EMAIL_SMTPPORT" => "email.smtpport",
      "SI_EMAIL_SECURE" => "email.secure",
      "SI_EMAIL_USE_LOCAL_SENDMAIL" => "email.use_local_sendmail",
      "SI_GATEWAY_SECRETS_KEY" => "encryption.gateway_secrets.key",
      "SI_NONCE_KEY" => "nonce.key",
      "SI_NONCE_TIMELIMIT" => "nonce.timelimit",
      // App branding (name, logo, footer) is in si_global_config - Admin → App appearance.
      "SI_DEBUG_LEVEL" => "debug.level",
      "SI_DEBUG_ERROR_REPORTING" => "debug.error_reporting",
      "SI_PHP_DATE_TIMEZONE" => "phpSettings.date.timezone",
      "SI_PHP_DISPLAY_STARTUP_ERRORS" => "phpSettings.display_startup_errors",
      "SI_PHP_DISPLAY_ERRORS" => "phpSettings.display_errors",
      "SI_PHP_LOG_ERRORS" => "phpSettings.log_errors",
      "SI_PHP_ERROR_LOG" => "phpSettings.error_log",
      "SI_S3_ENABLED" => "s3.enabled",
      "SI_S3_ENDPOINT" => "s3.endpoint",
      "SI_S3_KEY" => "s3.key",
      "SI_S3_SECRET" => "s3.secret",
      "SI_S3_BUCKET" => "s3.bucket",
      "SI_S3_REGION" => "s3.region",
  ];

  $formatValue = static function (string $value): string {
      $trimmed = trim($value);
      if ($trimmed === "") {
          return "\"\"";
      }
      if (preg_match("/^(true|false|yes|no|null)$/i", $trimmed) || preg_match("/^-?[0-9]+(?:\\.[0-9]+)?$/", $trimmed)) {
          return $trimmed;
      }
      return "\"" . addcslashes($value, "\\\"") . "\"";
  };

  foreach ($map as $env => $key) {
      $value = getenv($env);
      if ($value === false) {
          continue;
      }

      $replacement = sprintf("%-35s = %s", $key, $formatValue($value));
      $pattern = "/^" . preg_quote($key, "/") . "[[:space:]]*=.*$/m";
      $content = preg_replace($pattern, $replacement, $content, 1);
  }

  if (file_put_contents($path, $content) === false) {
      fwrite(STDERR, "Entrypoint: unable to write custom.config.php.\n");
      exit(1);
  }
'

# Wait for DB TCP port to be accepting connections before running patches.
# Hostname resolution was already confirmed above; this waits for the actual port.
if [ -n "${SI_DB_HOST}" ] && [ "${SI_DATABASE_ADAPTER:-pdo_mysql}" != "pdo_sqlite" ]; then
  _port="${SI_DB_PORT:-3306}"
  _max="${SI_DB_WAIT_MAX:-90}"
  if ! php -r "
    \$h = getenv('SI_DB_HOST');
    \$p = (int)(getenv('SI_DB_PORT') ?: 3306);
    \$max = (int)(getenv('SI_DB_WAIT_MAX') ?: 90);
    for (\$n = 0; \$n < \$max; \$n++) {
      \$fp = @fsockopen(\$h, \$p, \$errno, \$errstr, 1);
      if (\$fp) { fclose(\$fp); exit(0); }
      if (\$n < \$max - 1) sleep(1);
    }
    exit(1);
  " 2>/dev/null; then
    echo "Entrypoint: DB not accepting connections on ${SI_DB_HOST}:${_port} after ${_max}s." >&2
    exit 1
  fi
fi

# Auto-apply any pending SQL patches after the web installer has run (schema + essential data).
# Idempotent - already-applied patches are skipped. Set SI_AUTO_MIGRATE=false to disable.
case "${SI_AUTO_MIGRATE:-true}" in
  false|0|no|off) echo "Entrypoint: SI_AUTO_MIGRATE disabled - skipping SQL patches." ;;
  *) echo "Entrypoint: running SQL patches..."
     php /var/www/html/cli/run_patches.php || echo "Entrypoint: an SQL patch failed (see above). Starting anyway." ;;
esac

# The patch runner runs as root and may just have created these files.
if [ "${SI_DATABASE_ADAPTER:-pdo_mysql}" = "pdo_sqlite" ]; then
  chown -R www-data:www-data /var/www/html/databases/sqlite
fi
chown -R www-data:www-data /var/www/html/tmp

# Wait for PHP-FPM to be listening before starting nginx (avoids 502 on first request after cold start)
php -r "
  \$max = 30;
  for (\$n = 0; \$n < \$max; \$n++) {
    \$fp = @fsockopen('127.0.0.1', 9000, \$errno, \$errstr, 1);
    if (\$fp) { fclose(\$fp); exit(0); }
    if (\$n < \$max - 1) usleep(200000);
  }
  exit(1);
" || { echo "Entrypoint: PHP-FPM did not become ready on 127.0.0.1:9000." >&2; exit 1; }

# Run CMD (nginx -g "daemon off;"). Use full path so exec doesn't misinterpret args; skip leading "--".
case "${1:-nginx}" in
  --)
    shift; exec "$@" ;;
  nginx)
    exec /usr/sbin/nginx -g "daemon off;" ;;
  *)
    exec "$@" ;;
esac
