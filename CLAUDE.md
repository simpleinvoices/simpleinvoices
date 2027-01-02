# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Simple Invoices is a PHP web application for managing invoices, running since 2005. It is plain PHP (8.3 or newer, 8.4 in Docker and DDEV) without a framework, with Laravel Blade templates, Tabler for the UI, and MySQL/MariaDB, PostgreSQL or SQLite.

## Architecture

### How a request runs
1. `index.php` loads `include/init_pre.php` and `include/init.php` (config, database, login session, language, `$bladeView`).
2. `include/acl.php` and `include/check_permission.php` decide whether the user's role may open the page.
3. `?module=X&view=Y` runs `modules/X/Y.php`, which puts data in `$bladeView` with `assign()`.
4. `templates/default/X/Y.blade.php` is shown between the header, menu and footer. Views with `api`, `xml` or `ajax` in their name print their own output.

`GetCustomPath()` looks in `custom/modules/` and `custom/default_template/` first, so a site can override any page.

### Where things are
- `modules/` – one folder per feature. `modules/api/` holds the payment checkout pages, webhooks and cron.
- `templates/default/` – the app's pages. `templates/invoices/` – layouts for printed and PDF invoices.
- `include/class/` – invoices, payments, email, export, cron. `include/class/payment/gateway/` – one class per payment processor.
- `include/sql/` – query functions by subject, loaded by `include/sql_queries.php`. Use `dbQuery($sql, ':name', $value, ...)`, always with bound values.
- `include/sql_patches.php` – database upgrades, run by `include/sql/patches.php`.
- `include/js/` – the app's own JavaScript. `si-chart.js` draws all charts with Chart.js.
- `include/blade_helpers.php` – helper functions for templates.
- `config/config.php` – default settings. Local changes go in `config/custom.config.php`.

### Rules that are easy to miss
- **Organisations:** nearly every table has a `domain_id`. Every query must filter on it.
- **Three databases:** SQL must work on MySQL, PostgreSQL and SQLite. Use `$db_server` where they differ.
- **Copied totals:** invoices and payments keep copies of totals, names and currency in `denorm_*` columns. Call `invoice_denorm::refreshForInvoice()` after changing an invoice or its payments.
- **Database changes:** add a patch to `include/sql_patches.php` and make the same change in all of `databases/{mysql,pgsql,sqlite}/structure.sql`, `databases/mysql/Full_Simple_Invoices.sql` and the patch list in `databases/json/essential_data.json`.
- **Forms:** protect every change with `siNonce()` in the form and `requireCSRFProtection()` in the module.
- **Output:** `{{ }}` escapes; use `{!! !!}` only for HTML that is already safe.

### Text and languages
- No fixed text in templates, modules or JavaScript. Use `$LANG['key']`, and add the key to both `lang/en_US/lang.php` and `lang/en_GB/lang.php`.
- `en_US` is loaded first and the chosen language on top, so a key that a language lacks is shown in English.
- Put values in a text with `strtr($LANG['key'], ['{count}' => $n])`, so that translators can move them.
- JavaScript files get their text from `window.SI_GRID_LANG`, set in `templates/default/header.blade.php`.

### Libraries
- Composer: `illuminate/view` (Blade), mPDF, PHPMailer, HTML Purifier, PhpSpreadsheet, PhpWord, Monolog, Stripe, Mollie, `async-aws/s3` (logo storage).
- npm, copied to `templates/default/vendor/` by `scripts/copy-assets.js`: Tabler, Tom Select, HugeRTE, Chart.js, Inter.
- Neither `vendor/` nor `templates/default/vendor/` is in git.

## Development

```bash
ddev start                    # the whole app, with all three databases
composer install
npm ci && node scripts/copy-assets.js
```

`ddev seed` deletes the development database and fills it with sample data.

### Tests

```bash
ddev test-db mariadb          # also tests the upgrade from 2013.1.beta.8
ddev test-db postgres
ddev test-db sqlite
```

The tests are in `.ddev/scripts/db.php`. They install the app in a temporary database, then check pages, permissions, payments, emails and reports. Run all three after changing SQL.

### Other commands
- `php cli/run_patches.php` – apply database patches without the browser.
- `php cli/convert_templates.php <folder>` – convert templates with old Smarty-style tags to Blade. It keeps the originals as `.old`.
- `npm run build-docs` – build `docs-rspress/docs/` into `docs/`, which the app shows as its help. Edit only `docs-rspress/docs/`.

### Logs
`tmp/log/si.log` (application, payments), `tmp/log/php.log` (PHP errors). Compiled templates are in `tmp/cache/`.
