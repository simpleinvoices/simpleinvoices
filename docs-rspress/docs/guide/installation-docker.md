# Docker Installation <span class="badge bg-success">Recommended</span>

There are two ways to run Simple Invoices with Docker:

- **[The ready-made image](#quick-start)**: the quickest way, with nothing to build
- **[From the source code](#running-from-the-source-code)**: for changing the code, or for the extra services such as Adminer

## Quick Start

```bash
docker run -d --name simpleinvoices \
  -p 8080:80 \
  -v simpleinvoices_data:/var/www/html/databases/sqlite \
  -v simpleinvoices_logos:/var/www/html/templates/invoices/logos \
  -e DB_ENGINE=sqlite \
  simpleinvoices/simpleinvoices:latest
```

Open `http://localhost:8080`. The first page is the installer, where you choose the admin email and password.

The image runs on Intel/AMD and ARM computers, including Apple Silicon Macs. To use MySQL, MariaDB or PostgreSQL instead, copy an example from the [installation page](/guide/installation).

### Image Versions

| Tag | Use it for |
|-----|------------|
| `latest` | The newest version. It is updated after each change to the `master` branch, once it has passed an install test on SQLite, MySQL and PostgreSQL |
| `sha-<commit>` | One fixed version, for example to stay on a version or go back to it. See the [list of tags](https://hub.docker.com/r/simpleinvoices/simpleinvoices/tags) |

### Database Settings

| Variable | Description |
|----------|-------------|
| `DB_ENGINE` | `sqlite`, `mysql`, `mariadb` or `pgsql` |
| `DB_HOST` | Database hostname (not used by SQLite) |
| `DB_PORT` | Port of the database server. Default `3306`, or `5432` for PostgreSQL |
| `DB_NAME` | Database name |
| `DB_USER` | Database username |
| `DB_PASSWORD` | Database password |

These are short names for the `SI_...` settings [below](#environment-configuration). If you set both, the `SI_...` one is used. All the other `SI_...` settings work with the image too, for example `-e SI_EMAIL_HOST=smtp.example.com`.

### Settings to Change

The image starts with settings that are fine for a trial. Before real use, add these to the `docker run` command (or under `environment:` in `docker-compose.yml`):

| Variable | Why |
|----------|-----|
| `SI_NONCE_KEY` | Helps protect forms from forged requests. The built-in value is public, so use your own. Create one with `openssl rand -hex 32` |
| `SI_GATEWAY_SECRETS_KEY` | Encrypts payment gateway keys in the database. Create one with `openssl rand -hex 32`, and **keep a copy**: the saved keys cannot be read without it |
| `SI_PHP_DATE_TIMEZONE` | Your timezone, for example `Australia/Melbourne` |

Use the same values each time you recreate the container. If the app can be reached from the internet, put it behind a web server or proxy that provides HTTPS.

### Keeping Your Data

Anything that is not in a volume is deleted when the container is removed, which includes updates.

| What | Path in the container |
|------|-----------------------|
| SQLite database | `/var/www/html/databases/sqlite` |
| Uploaded biller logos (unless you use [S3](#s3-storage-optional)) | `/var/www/html/templates/invoices/logos` |

MySQL, MariaDB and PostgreSQL keep their data in the database container, so give that one a volume, as the [installation page](/guide/installation) examples do.

Already running SQLite without a volume? Copy the database out **before** you remove the container:

```bash
docker stop simpleinvoices
docker cp simpleinvoices:/var/www/html/databases/sqlite/. ./simpleinvoices-data
docker rm simpleinvoices

# Put it in the volume, then start with the Quick Start command
docker create --name si-copy -v simpleinvoices_data:/var/www/html/databases/sqlite simpleinvoices/simpleinvoices:latest
docker cp ./simpleinvoices-data/. si-copy:/var/www/html/databases/sqlite
docker rm si-copy
```

### Updating

Back up first. For SQLite, this copies the database to the current folder:

```bash
docker stop simpleinvoices
docker cp simpleinvoices:/var/www/html/databases/sqlite/. ./simpleinvoices-backup
```

Then get the new image and replace the container:

```bash
docker pull simpleinvoices/simpleinvoices:latest
docker rm -f simpleinvoices
# then run your docker run command again
```

With Docker Compose:

```bash
docker compose pull
docker compose up -d
```

Database updates are applied when the container starts. If one fails, the app still starts and the reason is in `docker logs simpleinvoices`.

## Running from the Source Code

The `Dockerfile` and `docker-compose.yml` in the repository build the image themselves and add a MariaDB database and Adminer.

```bash
# Clone the repository
git clone https://github.com/simpleinvoices/simpleinvoices.git
cd simpleinvoices

# Copy and configure environment
cp .env.example .env

# Edit .env: set your database credentials and configuration
# The default settings use MySQL/MariaDB with sensible defaults.

# Start with MySQL/MariaDB (default)
docker compose up -d

# Open http://localhost:8888 in your browser
```

The application will be available at `http://localhost:8888`. On the first run, the installer asks you to choose the admin email and password.

## Choosing a Database

Simple Invoices supports three database backends. Switch by editing your `.env` file and using the matching compose command:

### MySQL / MariaDB (default)

```bash
# .env: leave the MySQL block uncommented (defaults)
docker compose up -d
```

### PostgreSQL

Comment out the MySQL block in `.env`, uncomment the PostgreSQL block, then:

```bash
docker compose -f docker-compose.yml -f docker-compose.pgsql.yml up -d
```

### SQLite (no separate DB container)

Comment out the MySQL block, uncomment the SQLite block:

```bash
docker compose -f docker-compose.yml -f docker-compose.sqlite.yml up -d
```

## Environment Configuration

Copy `.env.example` to `.env` and adjust the following key settings:

### Database

| Variable | Description | Default |
|----------|-------------|---------|
| `SI_DATABASE_ADAPTER` | `pdo_mysql`, `pdo_pgsql`, or `pdo_sqlite` | `pdo_mysql` |
| `SI_DB_HOST` | Database hostname | `db` |
| `SI_DB_PORT` | Database port | `3306` |
| `SI_DB_USER` | Database username | `root` |
| `SI_DB_PASSWORD` | Database password | Set your own |
| `SI_DB_NAME` | Database name | `simple_invoices` |

### Application

| Variable | Description | Default |
|----------|-------------|---------|
| `APP_ENV` | Environment (`local`, `production`) | `local` |
| `APP_DEBUG` | Enable debug mode | `true` |
| `SI_APP_PORT` | Host port for the web app | `8888` |
| `DB_PORT` | Port on your computer for the database (only in this `.env` file) | `3307` |
| `ADMINER_PORT` | Host port for Adminer | `8081` |

### Authentication

| Variable | Description | Default |
|----------|-------------|---------|
| `SI_AUTHENTICATION_ENABLED` | Enable user login | `true` |
| `SI_AUTHENTICATION_ALLOW_PUBLIC_DOMAIN_REGISTRATION` | Allow self-registration | `false` |
| `SI_NONCE_KEY` | CSRF protection key | Random string |

### Email

| Variable | Description | Default |
|----------|-------------|---------|
| `SI_EMAIL_HOST` | SMTP server hostname | `localhost` |
| `SI_EMAIL_SMTP_AUTH` | Require SMTP authentication | `false` |
| `SI_EMAIL_USERNAME` | SMTP username | (empty) |
| `SI_EMAIL_PASSWORD` | SMTP password | (empty) |
| `SI_EMAIL_SMTPPORT` | SMTP port | `25` |
| `SI_EMAIL_SECURE` | Encryption (`tls`, `ssl`, or empty) | (empty) |
| `SI_EMAIL_USE_LOCAL_SENDMAIL` | Use server sendmail | `false` |

### Debug & Logging

| Variable | Description | Default |
|----------|-------------|---------|
| `SI_DEBUG_LEVEL` | Log level (`ALL`, `DEBUG`, `INFO`, `WARN`, `ERROR`, `FATAL`, `OFF`) | `All` |
| `SI_DEBUG_ERROR_REPORTING` | PHP error reporting level | `E_ERROR` |
| `SI_PHP_DATE_TIMEZONE` | Server timezone | `Europe/London` |
| `SI_PHP_DISPLAY_ERRORS` | Show errors in browser | `1` |
| `SI_PHP_ERROR_LOG` | Error log path | `tmp/log/php.log` |
| `SI_DB_WAIT_MAX` | Seconds to wait for DB before timeout | `90` |
| `SI_AUTO_MIGRATE` | Auto-apply DB patches on startup | `true` |

### Security

| Variable | Description |
|----------|-------------|
| `SI_GATEWAY_SECRETS_KEY` | 32-byte hex key for encrypting payment gateway credentials. Generate with: `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'` |

### S3 Storage (optional)

For storing biller logos on S3-compatible object storage:

| Variable | Description | Default |
|----------|-------------|---------|
| `SI_S3_ENABLED` | Enable S3 logo upload | `false` |
| `SI_S3_ENDPOINT` | S3 endpoint URL | (empty) |
| `SI_S3_KEY` | Access key | (empty) |
| `SI_S3_SECRET` | Secret key | (empty) |
| `SI_S3_BUCKET` | Bucket name | `si-biller-logos` |
| `SI_S3_REGION` | Region | `garage` |

> **Garage (self-hosted S3):** Run `docker compose -f docker-compose.yml -f docker-compose.s3.yml up -d`, then `bash scripts/setup-garage.sh` to create the bucket and generate credentials.

## Included Services

| Service | Description | Port |
|---------|-------------|------|
| **simpleinvoices** | PHP-FPM + Nginx serving the application | `8888` |
| **db** | MariaDB database (optional with SQLite) | `3307` |
| **adminer** | Web-based database management tool | `8081` |

Access Adminer at `http://localhost:8081` to browse or manage your database directly.

## Architecture

The Docker image is built with a **multi-stage Dockerfile**:

1. **Stage 1 (Node.js)**: Installs npm dependencies and copies frontend vendor assets into `templates/default/vendor/`. This stage is throwaway: only the built assets are kept.

2. **Stage 2 (PHP-FPM + Nginx)**: Alpine Linux with PHP 8.4, Nginx, and all required PHP extensions. Copies frontend assets from Stage 1, installs Composer dependencies, and configures Nginx to serve the application.

The final image contains **no Node.js**: only the compiled vendor assets. This keeps the image small and secure.

## Updating the Source Version

To update to the latest version (for the ready-made image, see [Updating](#updating)):

```bash
git pull
docker compose build --no-cache simpleinvoices
docker compose up -d
```

Database patches are applied automatically on startup (when `SI_AUTO_MIGRATE=true`).

## Stopping

```bash
# Stop all services (keeps volumes)
docker compose down

# Stop and remove volumes (deletes database data)
docker compose down -v
```

## Troubleshooting

### Port already in use

With `docker run`, change the first number in `-p 8080:80` to a free port. From the source code, change `SI_APP_PORT` in `.env`.

### Database connection refused

The app waits up to `SI_DB_WAIT_MAX` seconds (default 90) for the database to become ready. If you see connection errors, check that:

- The container is using the newest image: before January 2027, the image ignored the `DB_...` settings
- The database service is running: `docker compose ps`
- Database credentials match those in `.env` or your `docker-compose.yml`
- The database adapter matches your chosen compose profile

### Permission errors on `tmp/`

The Dockerfile sets correct permissions automatically (`chown -R www-data:www-data`). If you manually bind-mount the `tmp/` directory, ensure the host directory is writable by UID 82 (www-data in Alpine).

### Rebuilding after dependency changes

```bash
docker compose build --no-cache simpleinvoices
docker compose up -d
```

No-cache builds ensure fresh npm and composer installs.
