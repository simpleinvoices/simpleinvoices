<?php
/*
 * Run multi-statement SQL like the web installer, and provision essential_data.json
 * for a new organisation (domain) on an existing database.
 *
 * License: GPL v3 or above
 */

/**
 * Execute a multi-statement SQL script by splitting on semicolons.
 *
 * PDO::prepare() only handles a single statement, so passing an entire
 * structure.sql file in one call fails on PostgreSQL and SQLite (and is
 * unreliable on MySQL). Strips -- / # comments, splits on ';', runs each
 * statement via dbQuery(). Semicolons inside quoted values are left alone.
 */
function install_execute_sql_file($sql_content)
{
    $lines = explode("\n", $sql_content);
    $cleaned = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
            continue;
        }
        $cleaned[] = $trimmed;
    }

    // Split on semicolons, but not on those inside quoted values.
    preg_match_all("/(?:[^;']++|'[^']*+')++/", implode("\n", $cleaned), $matches);
    $statements = array_filter(array_map('trim', $matches[0]), 'strlen');

    global $db_server;
    if ($db_server === 'sqlite') {
        $statements = array_map(
            function ($stmt) {
                if (stripos($stmt, 'INSERT into') === 0) {
                    return 'INSERT OR IGNORE into' . substr($stmt, strlen('INSERT into'));
                }
                return $stmt;
            },
            $statements
        );
    }

    foreach ($statements as $stmt) {
        dbQuery($stmt);
    }

    if ($db_server === 'pgsql') {
        install_sync_pgsql_sequences();
    }

    return true;
}

/**
 * The install data sets ids explicitly, which PostgreSQL sequences do not notice.
 * Move each one past the highest id so the next normal insert does not clash.
 */
function install_sync_pgsql_sequences(): void
{
    $columns = dbQuery(
        "SELECT table_name, column_name FROM information_schema.columns
         WHERE table_schema = current_schema() AND column_default LIKE 'nextval(%'"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($columns as $c) {
        $table  = $c['table_name'];
        $column = $c['column_name'];
        dbQuery("SELECT setval(pg_get_serial_sequence('\"$table\"', '$column'), (SELECT COALESCE(MAX(\"$column\"), 0) + 1 FROM \"$table\"), false)");
    }
}

/**
 * Import essential_data.json for one domain (omit global/first-install-only tables).
 * Idempotent if bootstrap rows already exist.
 *
 * @param string|null $domainUiLanguage LOCALE/LANGUAGE for essential_data (e.g. chosen at registration).
 * @return bool true when domainHasEssentialBootstrapData is satisfied afterward
 */
function install_bootstrap_new_domain_essentials(int $targetDomainId, ?string $domainUiLanguage = null): bool
{
    if ($targetDomainId < 2) {
        return false;
    }
    if (domainHasEssentialBootstrapData($targetDomainId)) {
        return true;
    }
    if (!checkTableExists(TB_PREFIX . 'customers')) {
        return false;
    }

    try {
        $essentialSql = install_build_essential_data_sql($targetDomainId, false, $domainUiLanguage);
        if ($essentialSql !== '') {
            install_execute_sql_file($essentialSql);
        }
    } catch (Throwable $e) {
        return false;
    }

    return checkDataExists($targetDomainId);
}
