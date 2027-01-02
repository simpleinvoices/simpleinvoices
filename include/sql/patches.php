<?php

/** Installing and upgrading the database: patches, and the checks they need. */

require_once dirname(__DIR__) . '/global_app_settings.php';

function getSQLPatches() {

	$sql  = "SELECT * FROM ".TB_PREFIX."sql_patchmanager
	            WHERE NOT (sql_patch = '' AND sql_release='' AND sql_statement = '')
	            ORDER BY CAST(sql_patch_ref AS UNSIGNED) DESC";
	$sth = dbQuery($sql);
	return $sth->fetchAll();
}

//in this file are functions for all sql queries
function checkTableExists($table = "" ) {

	if ($table == "") $table = TB_PREFIX."biller";

	if (isset($GLOBALS['si_request_cache']['tables'][$table])) {
		return true;
	}

	global $LANG;
	global $dbh;
	global $config;
	switch ($config->database->adapter)
	{
		case "pdo_pgsql":
			$sth = $dbh->prepare('SELECT 1 FROM pg_tables WHERE schemaname = current_schema() AND tablename = :table LIMIT 1');
			$sth->execute(array(':table' => $table));
			break;

		case "pdo_sqlite":
			$sth = $dbh->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name = :table LIMIT 1");
			$sth->execute(array(':table' => $table));
			break;

		case "pdo_mysql":
		default:
			$sth = $dbh->prepare("SHOW TABLES LIKE :table");
			$sth->execute(array(':table' => $table));
			break;
	}

	if ($sth && $sth->fetch())
	{
		$GLOBALS['si_request_cache']['tables'][$table] = true;
		return true;
	} else {
		return false;
	}

}

function checkFieldExists($table,$field) {

	global $LANG;
	global $dbh;
	global $db_server;

	if ($db_server == 'pgsql') {
		$sql = "SELECT 1 FROM pg_attribute a INNER JOIN pg_class c ON (a.attrelid = c.oid) WHERE c.relkind = 'r' AND c.relname = :table AND a.attname = :field AND NOT a.attisdropped AND a.attnum > 0 LIMIT 1";
	} elseif ($db_server == 'sqlite') {
		// Use pragma_table_info() table-valued function (SQLite 3.16.0+)
		$sql = "SELECT 1 FROM pragma_table_info(:table) WHERE name = :field LIMIT 1";
	} else {
		$sql = "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE table_schema = DATABASE() AND column_name = :field AND table_name = :table LIMIT 1";
	}

	$sth = $dbh->prepare($sql);

	if ($sth && $sth->execute(array(':field' => $field, ':table' => $table))) {
		if ($sth->fetch()) {
			return true;
		} else {
			return false;
		}
	} else {
		return false;
	}
}

/**
 * Whether a MySQL index with the given name exists on the table (current database).
 * Used to make SQL patches safe when older installs already match newer schema.
 */
function checkMysqlIndexExists($table, $indexName) {
	global $dbh;
	global $config;
	if ($config->database->adapter !== 'pdo_mysql') {
		return false;
	}
	$sql = "SELECT 1 FROM information_schema.statistics
		WHERE table_schema = DATABASE()
		AND table_name = :table
		AND index_name = :index_name
		LIMIT 1";
	$sth = $dbh->prepare($sql);
	if ($sth && $sth->execute(array(':table' => $table, ':index_name' => $indexName))) {
		return (bool) $sth->fetch();
	}
	return false;
}

/**
 * ALTER TABLE for InnoDB migration: add secondary KEY on column if missing, else engine-only.
 */
function mysqlPatchAlterInnoDbWithKeyIfMissing($tableSuffix, $indexName, $columnName) {
	$table = TB_PREFIX . $tableSuffix;
	if (checkMysqlIndexExists($table, $indexName)) {
		return "ALTER TABLE `{$table}` ENGINE=InnoDB";
	}
	return "ALTER TABLE `{$table}` ADD KEY `{$indexName}` (`{$columnName}`), ENGINE=InnoDB";
}

/**
 * Locale / language tokens substituted into essential_data.json (LOCALE, LANGUAGE).
 */
function install_essential_data_locale_tokens(?string $installLanguage = null): array {
	$loc = 'en_GB';
	if ($installLanguage !== null && trim($installLanguage) !== '') {
		$candidate = si_normalize_registration_language($installLanguage);
		if ($candidate !== '') {
			$loc = $candidate;
		}
	} elseif (function_exists('getSystemDefaults') && function_exists('checkTableExists')
		&& checkTableExists(TB_PREFIX . 'system_defaults')) {
		$defaults = getSystemDefaults();
		if (is_array($defaults) && !empty($defaults['language'])) {
			$loc = (string) $defaults['language'];
		}
	}
	return [$loc, $loc];
}

/**
 * Keys in essential_data.json that are global or first-install-only. They must not
 * be re-imported when provisioning a new domain on an existing database.
 */
function install_essential_data_global_table_keys(): array {
	return [
		'si_sql_patchmanager',
		'si_extensions',
		'si_invoice_type',
		'si_products_attribute_type',
		'si_user',
		'si_user_domain',
		'si_user_role',
	];
}

/**
 * Build concatenated INSERT SQL from essential_data.json for one domain.
 *
 * @param int         $targetDomainId      Substituted for DOMAIN-ID placeholders.
 * @param bool        $includeGlobalTables If false, omit patch manager, roles, demo user, etc.
 * @param string|null $domainUiLanguage    If set, LOCALE/LANGUAGE in essential_data (e.g. public registration).
 */
function install_build_essential_data_sql(int $targetDomainId, bool $includeGlobalTables, ?string $domainUiLanguage = null): string {
	$path = realpath(dirname(__DIR__, 2) . '/databases/json/essential_data.json');
	if ($path === false || !is_readable($path)) {
		throw new RuntimeException('essential_data.json not found or not readable');
	}
	$data = json_decode(file_get_contents($path), true);
	if (!is_array($data)) {
		throw new RuntimeException('essential_data.json is not valid JSON');
	}
	if (!$includeGlobalTables) {
		foreach (install_essential_data_global_table_keys() as $key) {
			unset($data[$key]);
		}
	}
	$json = json_encode($data);
	if ($json === false) {
		throw new RuntimeException('Failed to encode essential data');
	}
	if ($domainUiLanguage !== null && $domainUiLanguage !== '') {
		$locale          = si_normalize_registration_language($domainUiLanguage);
		$languageToken   = $locale;
	} else {
		[$locale, $languageToken] = install_essential_data_locale_tokens();
	}
	$pattern_find    = ['si_', 'DOMAIN-ID', 'LOCALE', 'LANGUAGE'];
	$pattern_replace = [TB_PREFIX, (string) $targetDomainId, $locale, $languageToken];
	$json = str_replace($pattern_find, $pattern_replace, $json);
	$decoded = json_decode($json, true);
	if (!is_array($decoded)) {
		throw new RuntimeException('essential data replace produced invalid JSON');
	}
	$ij = new importjson();
	return $ij->process($decoded);
}

/**
 * Whether essential bootstrap rows exist for a domain (custom fields + preferences).
 */
function domainHasEssentialBootstrapData(int $domainId): bool {
	if (!checkTableExists(TB_PREFIX . 'custom_fields') || !checkTableExists(TB_PREFIX . 'preferences')) {
		return false;
	}
	try {
		$sth = dbQuery(
			'SELECT 1 FROM ' . TB_PREFIX . 'custom_fields WHERE domain_id = :d LIMIT 1',
			':d',
			$domainId
		);
		if (!$sth || !$sth->fetch()) {
			return false;
		}
		$sth = dbQuery(
			'SELECT 1 FROM ' . TB_PREFIX . 'preferences WHERE domain_id = :d LIMIT 1',
			':d',
			$domainId
		);
		return (bool) ($sth && $sth->fetch());
	} catch (Exception $e) {
		return false;
	}
}

/**
 * Whether essential data exists for the current (or given) domain.
 *
 * When the database has no recorded patches yet, behaviour matches a fresh
 * database: we only look for bootstrap rows for the domain (not other domains).
 *
 * @param int|null $domainId Defaults to the authenticated session domain, or 1.
 */
function checkDataExists(?int $domainId = null): bool {
	global $auth_session;
	if ($domainId === null) {
		$domainId = isset($auth_session->domain_id) ? (int) $auth_session->domain_id : 1;
	}
	return domainHasEssentialBootstrapData($domainId);
}

function getNumberOfDoneSQLPatches() {
	$count = &$GLOBALS['si_request_cache']['patch_count'];
	return $count ??= (int) dbQuery("SELECT count(sql_patch) AS count FROM ".TB_PREFIX."sql_patchmanager")->fetchColumn();
}

function getNumberOfDonePatches() {

	if (!checkTableExists(TB_PREFIX . 'sql_patchmanager')) {
		return 0;
	}

	$check_patches_sql = "SELECT max(sql_patch_ref) AS count FROM ".TB_PREFIX."sql_patchmanager ";
	$sth = dbQuery($check_patches_sql);

	$patches = $sth->fetch();

	//Returns number of patches applied
	$count = is_array($patches) ? ($patches['count'] ?? null) : null;

	return ($count === null || $count === '') ? 0 : (int) $count;
}

function getNumberOfPatches() {
	// Loading sql_patches.php checks the whole database structure, so only read the newest number from it.
	preg_match_all('/\$patch\[\'(\d+)\'\]\[\'patch\'\]/', file_get_contents(dirname(__DIR__) . '/sql_patches.php'), $m);
	//Returns number of patches to be applied
	return max(array_map('intval', $m[1])) - getNumberOfDonePatches();
}

function runPatches() {
	global $patch;
	global $db_server;
	global $dbh;
	#DEFINE SQL PATCH

	$display_block = "";

	if ($db_server == 'pgsql') {
		$sql = "SELECT 1 FROM pg_tables WHERE schemaname = current_schema() AND tablename ='".TB_PREFIX."sql_patchmanager'";
	} elseif ($db_server == 'sqlite') {
		$sql = "SELECT 1 FROM sqlite_master WHERE type='table' AND name='".TB_PREFIX."sql_patchmanager'";
	} else {
		$sql = "SHOW TABLES LIKE '".TB_PREFIX."sql_patchmanager'";
	}
	$sth = dbQuery($sql);
	$rows = $sth->fetchAll();

	$patch_page=array();	

	if(count($rows) == 1) {

		if ($db_server == 'pgsql') {
			// Yay!  Transactional DDL
			$dbh->beginTransaction();
		}
		for($i=0;$i < count($patch);$i++) {
//			run_sql_patch($i,$patch[$i]); // use instead of following line if patch application status display is to be suppressed
			$patch_page['rows'][$i] = run_sql_patch($i,$patch[$i]);
			if ($patch_page['rows'][$i]['result'] === 'failed') {
				$patch_page['failed'] = $patch_page['rows'][$i];
				break; // later patches can depend on this one
			}
		}
		if ($db_server == 'pgsql') {
			// Yay!  Transactional DDL
			if (isset($patch_page['failed'])) {
				$dbh->rollBack();
				$patch_page['rows'] = array();
			} else {
				$dbh->commit();
			}
		}

		// Keep only the rows that were actually applied (not already-skipped ones)
		$applied = array_values(array_filter($patch_page['rows'], function($r) {
			return isset($r['result']) && $r['result'] === 'done';
		}));
		$patch_page['rows']    = array_reverse($applied);
		$patch_page['applied_count'] = count($applied);
		$patch_page['mode']    = isset($patch_page['failed']) ? 'failed' : 'run';
		$patch_page['refresh'] = 5;
	}
	else {

		$patch_page['mode'] = 'init';
		$patch_page['init_log'] = initialise_sql_patch();

	}

	global $bladeView;
	$bladeView-> assign("page",$patch_page);

}

function backupStep() {
	global $patch;
	$pending = 0;
	for ($p = 0; $p < count($patch); $p++) {
		if (!check_sql_patch($p, $patch[$p]['name'])) {
			$pending++;
		}
	}
	$patch_page = array(
		'mode'          => 'backup',
		'pending_count' => $pending,
	);
	global $bladeView;
	$bladeView->assign("page", $patch_page);
}

function donePatches() {
	$patch_page['mode']    = 'done';
	$patch_page['refresh'] = 3;
	global $bladeView;
	$bladeView->assign("page", $patch_page);
}

function listPatches() {
	global $patch;

	$pending = array();
	for ($p = 0; $p < count($patch); $p++) {
		if (!check_sql_patch($p, $patch[$p]['name'])) {
			$pending[] = array(
				'id'   => $p,
				'name' => htmlsafe($patch[$p]['name']),
				'date' => htmlsafe($patch[$p]['date']),
			);
		}
	}

	// Show highest patch ID first
	$pending = array_reverse($pending);

	$patch_page = array(
		'mode'          => 'list',
		'pending_count' => count($pending),
		'rows'          => $pending,
	);

	global $bladeView;
	$bladeView->assign("page", $patch_page);
}

function check_sql_patch($check_sql_patch_ref, $check_sql_patch_field) {
   	$sql = "SELECT * FROM ".TB_PREFIX."sql_patchmanager WHERE sql_patch_ref = :patch" ;
	$sth = dbQuery($sql, ':patch', $check_sql_patch_ref);

	if(count($sth->fetchAll()) > 0) {
		return true;
	}
	return false;
}

/**
 * SQL patch 338: add denormalised list columns to si_invoices (see invoice_denorm).
 */
function si_patch338_invoice_denorm_columns(): void {
	global $db_server;
	$t = TB_PREFIX . 'invoices';
	if ($db_server === 'mysql') {
		$defs = [
			'denorm_invoice_total'           => 'DECIMAL(25,6) NOT NULL DEFAULT 0',
			'denorm_amount_paid'             => 'DECIMAL(25,6) NOT NULL DEFAULT 0',
			'denorm_amount_owing'            => 'DECIMAL(25,6) NOT NULL DEFAULT 0',
			'denorm_biller_name'             => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_customer_name'           => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_index_name'              => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_index_id'                => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_preference_description'  => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_preference_status'       => 'SMALLINT NOT NULL DEFAULT 0',
		];
		$add = [];
		foreach ($defs as $col => $def) {
			if (!checkFieldExists($t, $col)) {
				$add[] = 'ADD COLUMN `' . $col . '` ' . $def;
			}
		}
		if ($add !== []) {
			dbQuery('ALTER TABLE `' . $t . '` ' . implode(', ', $add));
		}
		return;
	}
	if ($db_server === 'pgsql') {
		$defs = [
			'denorm_invoice_total'           => 'NUMERIC(25,6) NOT NULL DEFAULT 0',
			'denorm_amount_paid'              => 'NUMERIC(25,6) NOT NULL DEFAULT 0',
			'denorm_amount_owing'             => 'NUMERIC(25,6) NOT NULL DEFAULT 0',
			'denorm_biller_name'             => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_customer_name'           => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_index_name'              => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_index_id'                => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_preference_description'  => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_preference_status'       => 'SMALLINT NOT NULL DEFAULT 0',
		];
		foreach ($defs as $col => $def) {
			dbQuery("ALTER TABLE {$t} ADD COLUMN IF NOT EXISTS {$col} {$def}");
		}
		return;
	}
	$sqliteCols = [
		'denorm_invoice_total'           => 'REAL NOT NULL DEFAULT 0',
		'denorm_amount_paid'             => 'REAL NOT NULL DEFAULT 0',
		'denorm_amount_owing'            => 'REAL NOT NULL DEFAULT 0',
		'denorm_biller_name'             => 'TEXT NOT NULL DEFAULT \'\'',
		'denorm_customer_name'           => 'TEXT NOT NULL DEFAULT \'\'',
		'denorm_index_name'              => 'TEXT NOT NULL DEFAULT \'\'',
		'denorm_index_id'                => 'TEXT NOT NULL DEFAULT \'\'',
		'denorm_preference_description'  => 'TEXT NOT NULL DEFAULT \'\'',
		'denorm_preference_status'       => 'INTEGER NOT NULL DEFAULT 0',
	];
	foreach ($sqliteCols as $col => $def) {
		if (!checkFieldExists($t, $col)) {
			dbQuery("ALTER TABLE {$t} ADD COLUMN {$col} {$def}");
		}
	}
}

/**
 * SQL patch 339: denormalised display strings on si_payment for the payments grid.
 */
function si_patch339_payment_denorm_columns(): void {
	global $db_server;
	$t = TB_PREFIX . 'payment';
	if ($db_server === 'mysql') {
		$defs = [
			'denorm_invoice_index_name' => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_biller_name'         => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
			'denorm_customer_name'       => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
		];
		$add = [];
		foreach ($defs as $col => $def) {
			if (!checkFieldExists($t, $col)) {
				$add[] = 'ADD COLUMN `' . $col . '` ' . $def;
			}
		}
		if ($add !== []) {
			dbQuery('ALTER TABLE `' . $t . '` ' . implode(', ', $add));
		}
		return;
	}
	if ($db_server === 'pgsql') {
		dbQuery("ALTER TABLE {$t} ADD COLUMN IF NOT EXISTS denorm_invoice_index_name VARCHAR(255) NOT NULL DEFAULT ''");
		dbQuery("ALTER TABLE {$t} ADD COLUMN IF NOT EXISTS denorm_biller_name VARCHAR(255) NOT NULL DEFAULT ''");
		dbQuery("ALTER TABLE {$t} ADD COLUMN IF NOT EXISTS denorm_customer_name VARCHAR(255) NOT NULL DEFAULT ''");
		return;
	}
	$sqliteCols = [
		'denorm_invoice_index_name' => 'TEXT NOT NULL DEFAULT \'\'',
		'denorm_biller_name'         => 'TEXT NOT NULL DEFAULT \'\'',
		'denorm_customer_name'       => 'TEXT NOT NULL DEFAULT \'\'',
	];
	foreach ($sqliteCols as $col => $def) {
		if (!checkFieldExists($t, $col)) {
			dbQuery("ALTER TABLE {$t} ADD COLUMN {$col} {$def}");
		}
	}
}

/**
 * SQL patch 379: denormalised invoice currency on si_payment (grid/reports; same as invoice).
 */
function si_patch379_payment_currency_denorm_columns(): void {
	global $db_server;
	$t   = TB_PREFIX . 'payment';
	$inv = TB_PREFIX . 'invoices';
	if ($db_server === 'mysql') {
		$defs = [
			'denorm_currency_sign' => 'VARCHAR(50) NOT NULL DEFAULT \'\'',
			'denorm_currency_code' => 'VARCHAR(25) NOT NULL DEFAULT \'\'',
		];
		$add = [];
		foreach ($defs as $col => $def) {
			if (!checkFieldExists($t, $col)) {
				$add[] = 'ADD COLUMN `' . $col . '` ' . $def;
			}
		}
		if ($add !== []) {
			dbQuery('ALTER TABLE `' . $t . '` ' . implode(', ', $add));
		}
		if (checkFieldExists($t, 'denorm_currency_sign') && checkFieldExists($inv, 'currency_sign')) {
			dbQuery(
				'UPDATE `' . $t . '` p INNER JOIN `' . $inv . '` iv ON (p.ac_inv_id = iv.id AND p.domain_id = iv.domain_id) '
				. 'SET p.denorm_currency_sign = COALESCE(iv.currency_sign, \'\'), p.denorm_currency_code = COALESCE(iv.denorm_currency_code, \'\')'
			);
		}
		return;
	}
	if ($db_server === 'pgsql') {
		dbQuery("ALTER TABLE {$t} ADD COLUMN IF NOT EXISTS denorm_currency_sign VARCHAR(50) NOT NULL DEFAULT ''");
		dbQuery("ALTER TABLE {$t} ADD COLUMN IF NOT EXISTS denorm_currency_code VARCHAR(25) NOT NULL DEFAULT ''");
		if (checkFieldExists($inv, 'currency_sign')) {
			dbQuery(
				"UPDATE {$t} p SET denorm_currency_sign = COALESCE(iv.currency_sign, ''), denorm_currency_code = COALESCE(iv.denorm_currency_code, '') "
				. "FROM {$inv} iv WHERE p.ac_inv_id = iv.id AND p.domain_id = iv.domain_id"
			);
		}
		return;
	}
	$sqliteCols = [
		'denorm_currency_sign' => 'TEXT NOT NULL DEFAULT \'\'',
		'denorm_currency_code' => 'TEXT NOT NULL DEFAULT \'\'',
	];
	foreach ($sqliteCols as $col => $def) {
		if (!checkFieldExists($t, $col)) {
			dbQuery("ALTER TABLE {$t} ADD COLUMN {$col} {$def}");
		}
	}
	if (checkFieldExists($inv, 'currency_sign')) {
		dbQuery(
			'UPDATE ' . $t . ' AS p SET denorm_currency_sign = COALESCE((SELECT iv.currency_sign FROM ' . $inv
			. ' iv WHERE iv.id = p.ac_inv_id AND iv.domain_id = p.domain_id), \'\')'
		);
		dbQuery(
			'UPDATE ' . $t . ' AS p SET denorm_currency_code = COALESCE((SELECT iv.denorm_currency_code FROM ' . $inv
			. ' iv WHERE iv.id = p.ac_inv_id AND iv.domain_id = p.domain_id), \'\')'
		);
	}
}

/**
 * SQL patch 340: populate denormalised columns for all invoices (all domains).
 */
function si_patch340_backfill_invoice_denorm(): void {
	$sth = dbQuery('SELECT DISTINCT domain_id FROM ' . TB_PREFIX . 'invoices');
	$domains = $sth->fetchAll(PDO::FETCH_COLUMN, 0);
	foreach ($domains as $did) {
		invoice_denorm::rebuildDomain((int) $did);
	}
}

function si_patch384_denorm_index_id(): void {
	global $db_server;
	if (!checkFieldExists(TB_PREFIX . 'invoices', 'denorm_index_id')) {
		if ($db_server === 'mysql') {
			dbQuery("ALTER TABLE `" . TB_PREFIX . "invoices` ADD COLUMN `denorm_index_id` VARCHAR(255) NOT NULL DEFAULT ''");
		} else {
			dbQuery("ALTER TABLE " . TB_PREFIX . "invoices ADD COLUMN denorm_index_id VARCHAR(255) NOT NULL DEFAULT ''");
		}
	}
	// Patch 385 fills it in, once every column the rebuild needs exists.
}

/**
 * SQL patch 386: finish what older versions of the upgrade missed but still recorded as done.
 */
function si_patch386_repair_invoices(): void {
	global $db_server;
	$t = TB_PREFIX . 'invoices';
	if ($db_server === 'mysql') {
		// A zero default date makes current MySQL refuse every later change to this table.
		dbQuery("ALTER TABLE `{$t}` MODIFY `date` DATETIME NOT NULL");
		dbQuery(mysqlPatchAlterInnoDbWithKeyIfMissing('invoices', 'id', 'id'));
		if (!checkMysqlIndexExists($t, 'si_inv_dom_pref_date')) {
			dbQuery("ALTER TABLE `{$t}` ADD INDEX `si_inv_dom_pref_date` (`domain_id`, `preference_id`, `date`)");
		}
		si_patch341_invoice_denorm_indexes();
	}

	// Give invoices from before currencies existed the currency of their preference,
	// unless the invoice shows a different sign.
	$groups = dbQuery("SELECT DISTINCT i.domain_id, i.preference_id, i.currency_sign, c.id AS currency_id, c.currency_sign AS expected
		FROM {$t} i
		INNER JOIN " . TB_PREFIX . "preferences p ON p.pref_id = i.preference_id AND p.domain_id = i.domain_id
		INNER JOIN " . TB_PREFIX . "currency c ON c.id = p.currency_id AND c.domain_id = p.domain_id
		WHERE i.currency_id IS NULL")->fetchAll(PDO::FETCH_ASSOC);
	foreach ($groups as $g) {
		$sign = CurrencySignHelper::forDisplay($g['currency_sign']);
		if ($sign !== '' && $sign !== CurrencySignHelper::forDisplay($g['expected'])) {
			continue;
		}
		dbQuery("UPDATE {$t} SET currency_id = :cid WHERE currency_id IS NULL AND domain_id = :did AND preference_id = :pid
				AND COALESCE(currency_sign, '') = :sign",
			':cid', (int) $g['currency_id'], ':did', (int) $g['domain_id'],
			':pid', (int) $g['preference_id'], ':sign', (string) $g['currency_sign']);
	}
	si_patch340_backfill_invoice_denorm();

	// The default footer pointed at website pages that no longer exist. Leave changed ones alone.
	$new = si_global_config_seed_values();
	$old = [
		'app_website' => 'http://www.simpleinvoices.org', 'app_footer_link1_url' => 'http://www.simpleinvoices.org',
		'app_footer_link2_url' => 'http://www.simpleinvoices.org/+', 'app_footer_link3_url' => 'http://www.simpleinvoices.org/blog',
		'app_footer_link4_url' => 'http://www.simpleinvoices.org/forum',
	];
	$labels = ['app_footer_link2_url' => 'Forum', 'app_footer_link3_url' => 'Blog'];
	$config_table = TB_PREFIX . 'global_config';
	foreach ($old as $name => $url) {
		$changed = dbQuery("UPDATE {$config_table} SET value = :new WHERE name = :name AND value = :old",
			':new', $new[$name], ':name', $name, ':old', $url);
		if (isset($labels[$name]) && $changed && $changed->rowCount() > 0) {
			$label = str_replace('_url', '_label', $name);
			dbQuery("UPDATE {$config_table} SET value = :new WHERE name = :name AND value = :old",
				':new', $new[$label], ':name', $label, ':old', $labels[$name]);
		}
	}
}

/**
 * SQL patch 387: indexes for product, stock, date and numbering lookups, and correct totals
 * on invoices made by recurrence, which were saved as zero.
 */
function si_patch387_indexes_and_totals(): void {
	global $db_server;
	$indexes = [
		'si_ii_dom_product' => ['invoice_items', 'domain_id, product_id, invoice_id, quantity'],
		'si_invt_dom_product' => ['inventory', 'domain_id, product_id'],
		'si_inv_dom_date' => ['invoices', 'domain_id, date'],
		'si_index_lookup' => ['index', $db_server === 'mysql' ? 'domain_id, node(20), sub_node(20)' : 'domain_id, node, sub_node'],
	];
	foreach ($indexes as $name => [$table, $columns]) {
		$table = TB_PREFIX . $table;
		if ($db_server !== 'mysql') {
			dbQuery("CREATE INDEX IF NOT EXISTS {$name} ON {$table} ({$columns})");
		} elseif (!checkMysqlIndexExists($table, $name)) {
			dbQuery("ALTER TABLE `{$table}` ADD KEY `{$name}` ({$columns})");
		}
	}
	si_patch340_backfill_invoice_denorm();
}

function si_patch385_payment_locale_column_and_rebuild(): void {
	global $db_server;
	$t = TB_PREFIX . 'payment';
	if (!checkFieldExists($t, 'denorm_currency_locale')) {
		if ($db_server === 'mysql') {
			dbQuery('ALTER TABLE `' . $t . '` ADD COLUMN `denorm_currency_locale` VARCHAR(32) NOT NULL DEFAULT \'\'');
		} elseif ($db_server === 'pgsql') {
			dbQuery("ALTER TABLE {$t} ADD COLUMN IF NOT EXISTS denorm_currency_locale VARCHAR(32) NOT NULL DEFAULT ''");
		} else {
			dbQuery("ALTER TABLE {$t} ADD COLUMN denorm_currency_locale TEXT NOT NULL DEFAULT ''");
		}
	}
	// Patch 366's combined UPDATE (see si_patch379_payment_currency_denorm_columns()
	// above) referenced this column before it existed, so on any database that has
	// already run patches 356-358/384, that UPDATE failed atomically every time -
	// leaving denorm_invoice_index_name/denorm_biller_name/denorm_customer_name blank
	// on si_payment too, not just the currency columns. Do a full rebuild rather than
	// just backfilling the one column.
	$sth = dbQuery('SELECT DISTINCT domain_id FROM ' . TB_PREFIX . 'invoices');
	$domains = $sth->fetchAll(PDO::FETCH_COLUMN, 0);
	foreach ($domains as $did) {
		invoice_denorm::rebuildDomain((int) $did);
	}
}

function si_patch379_backfill_preference_currency_id(): void {
	require_once dirname(__DIR__) . '/class/siCurrencies.php';
	require_once dirname(__DIR__) . '/class/CurrencySignHelper.php';

	$rows = dbQuery('SELECT pref_id, domain_id, pref_currency_sign FROM ' . TB_PREFIX . 'preferences
		WHERE currency_id IS NULL AND pref_currency_sign IS NOT NULL AND pref_currency_sign != \'\'')
		->fetchAll(PDO::FETCH_ASSOC);

	if (empty($rows)) {
		return;
	}

	$domainIds = array_unique(array_map('intval', array_column($rows, 'domain_id')));
	foreach ($domainIds as $did) {
		siCurrencies::seedDefaults($did);
	}

	foreach ($rows as $row) {
		$domainId = (int) $row['domain_id'];
		$sign     = CurrencySignHelper::forDisplay($row['pref_currency_sign']);
		if ($sign === '') {
			continue;
		}

		$currRow = siCurrencies::findBySign($domainId, $sign)
			?: siCurrencies::findOrCreate($domainId, $sign);

		if ($currRow && !empty($currRow['id'])) {
			dbQuery('UPDATE ' . TB_PREFIX . 'preferences SET currency_id = :cid
				WHERE pref_id = :pid AND domain_id = :did',
				':cid', (int) $currRow['id'],
				':pid', (int) $row['pref_id'],
				':did', $domainId);
		}
    }
}

function si_patch381_tax_id_columns(): void {
    global $db_server;
    $prefix = TB_PREFIX;

    if ($db_server !== 'mysql') {
        foreach (['biller', 'customers'] as $table) {
            foreach (['tax_id_name_1', 'tax_id_label_1', 'tax_id_name_2', 'tax_id_label_2'] as $col) {
                if (!checkFieldExists($prefix . $table, $col)) {
                    dbQuery("ALTER TABLE {$prefix}{$table} ADD COLUMN {$col} VARCHAR(255) DEFAULT NULL");
                }
            }
        }
        return;
    }

    $biller = "{$prefix}biller";
    $customers = "{$prefix}customers";

    // Convert oversized varchar(768) gateway key/secret columns to TEXT
    // to stay under MySQL's 65535-byte row size limit.
    $text_columns = [
        'stripe_secret_key',
        'stripe_webhook_secret',
        'paypal_client_secret',
        'mollie_api_key',
        'authorizenet_login_id',
        'authorizenet_transaction_key',
        'authorizenet_signature_key',
        'eway_api_key',
        'eway_api_password',
        'coinbase_api_key',
        'coinbase_webhook_secret',
        'adyen_api_key',
        'adyen_hmac_key',
    ];

    foreach ($text_columns as $col) {
        dbQuery("ALTER TABLE `{$biller}` MODIFY COLUMN `{$col}` TEXT DEFAULT NULL");
    }

    if (!checkFieldExists($biller, 'tax_id_name_1')) {
        dbQuery("ALTER TABLE `{$biller}` ADD COLUMN `tax_id_name_1` varchar(255) DEFAULT NULL AFTER `bank_routing_sort_code`");
    }
    if (!checkFieldExists($biller, 'tax_id_label_1')) {
        dbQuery("ALTER TABLE `{$biller}` ADD COLUMN `tax_id_label_1` varchar(255) DEFAULT NULL AFTER `tax_id_name_1`");
    }
    if (!checkFieldExists($biller, 'tax_id_name_2')) {
        dbQuery("ALTER TABLE `{$biller}` ADD COLUMN `tax_id_name_2` varchar(255) DEFAULT NULL AFTER `tax_id_label_1`");
    }
    if (!checkFieldExists($biller, 'tax_id_label_2')) {
        dbQuery("ALTER TABLE `{$biller}` ADD COLUMN `tax_id_label_2` varchar(255) DEFAULT NULL AFTER `tax_id_name_2`");
    }

    if (!checkFieldExists($customers, 'tax_id_name_1')) {
        dbQuery("ALTER TABLE `{$customers}` ADD COLUMN `tax_id_name_1` varchar(255) DEFAULT NULL AFTER `custom_field4`");
    }
    if (!checkFieldExists($customers, 'tax_id_label_1')) {
        dbQuery("ALTER TABLE `{$customers}` ADD COLUMN `tax_id_label_1` varchar(255) DEFAULT NULL AFTER `tax_id_name_1`");
    }
    if (!checkFieldExists($customers, 'tax_id_name_2')) {
        dbQuery("ALTER TABLE `{$customers}` ADD COLUMN `tax_id_name_2` varchar(255) DEFAULT NULL AFTER `tax_id_label_1`");
    }
    if (!checkFieldExists($customers, 'tax_id_label_2')) {
        dbQuery("ALTER TABLE `{$customers}` ADD COLUMN `tax_id_label_2` varchar(255) DEFAULT NULL AFTER `tax_id_name_2`");
    }
}

/**
 * SQL patch 341: secondary indexes on si_invoices for domain-scoped lists, charts,
 * and filters that use denorm_* (manage grid sort, customer/biller scoping, owing buckets).
 */
function si_patch341_invoice_denorm_indexes(): void {
	global $db_server;
	$t = TB_PREFIX . 'invoices';
	if ($db_server === 'mysql') {
		$indexes = [
			'si_inv_dom_cust'       => '(`domain_id`, `customer_id`)',
			'si_inv_dom_biller'     => '(`domain_id`, `biller_id`)',
			'si_inv_dom_idxid'      => '(`domain_id`, `index_id`)',
			'si_inv_dom_pstat_owing' => '(`domain_id`, `denorm_preference_status`, `denorm_amount_owing`)',
		];
		foreach ($indexes as $name => $cols) {
			if (! checkMysqlIndexExists($t, $name)) {
				dbQuery("ALTER TABLE `{$t}` ADD KEY `{$name}` {$cols}");
			}
		}
		return;
	}
	if ($db_server === 'pgsql') {
		$stmts = [
			"CREATE INDEX IF NOT EXISTS si_inv_dom_cust ON {$t} (domain_id, customer_id)",
			"CREATE INDEX IF NOT EXISTS si_inv_dom_biller ON {$t} (domain_id, biller_id)",
			"CREATE INDEX IF NOT EXISTS si_inv_dom_idxid ON {$t} (domain_id, index_id)",
			"CREATE INDEX IF NOT EXISTS si_inv_dom_pstat_owing ON {$t} (domain_id, denorm_preference_status, denorm_amount_owing)",
		];
		foreach ($stmts as $sql) {
			dbQuery($sql);
		}
		return;
	}
	$stmts = [
		"CREATE INDEX IF NOT EXISTS si_inv_dom_cust ON {$t} (domain_id, customer_id)",
		"CREATE INDEX IF NOT EXISTS si_inv_dom_biller ON {$t} (domain_id, biller_id)",
		"CREATE INDEX IF NOT EXISTS si_inv_dom_idxid ON {$t} (domain_id, index_id)",
		"CREATE INDEX IF NOT EXISTS si_inv_dom_pstat_owing ON {$t} (domain_id, denorm_preference_status, denorm_amount_owing)",
	];
	foreach ($stmts as $sql) {
		dbQuery($sql);
	}
}

/** SQL patch 388: what Coinbase Business and Forte Checkout need beyond the settings of the services they replaced. */
function si_patch388_gateway_settings(): void {
	global $db_server;
	$switch  = ($db_server === 'mysql' ? 'TINYINT(1)' : 'SMALLINT') . ' NOT NULL DEFAULT 1';
	$columns = [
		'coinbase_api_secret'         => 'TEXT DEFAULT NULL',
		'coinbase_test_mode'          => $switch,
		'paymentsgateway_secure_key'  => 'TEXT DEFAULT NULL',
		'paymentsgateway_webhook_key' => 'TEXT DEFAULT NULL',
		'paymentsgateway_location_id' => 'VARCHAR(20) DEFAULT NULL',
		'paymentsgateway_test_mode'   => $switch,
	];
	foreach ($columns as $name => $type) {
		if (!checkFieldExists(TB_PREFIX . 'biller', $name)) {
			dbQuery('ALTER TABLE ' . TB_PREFIX . "biller ADD COLUMN $name $type");
		}
	}
}

/**
 * SQLite cannot DROP the table-level UNIQUE(email) via a portable one-liner.
 * Rebuild si_user without that constraint, preserving data and auth columns.
 */
function si_sqlite_patch335_rebuild_si_user(): void {
	global $dbh;
	$t    = TB_PREFIX . 'user';
	$tmp  = $t . '__si_auth_rebuild';
	$sqls = array(
		"CREATE TABLE {$tmp} (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			email TEXT DEFAULT NULL,
			name TEXT DEFAULT NULL,
			role_id INTEGER DEFAULT NULL,
			domain_id INTEGER NOT NULL DEFAULT 0,
			password TEXT DEFAULT NULL,
			enabled INTEGER NOT NULL DEFAULT 1,
			user_id INTEGER NOT NULL DEFAULT 0,
			auth_staff_email TEXT DEFAULT NULL,
			auth_customer_key TEXT DEFAULT NULL
		)",
		"INSERT INTO {$tmp} SELECT id, email, name, role_id, domain_id, password, enabled, user_id, auth_staff_email, auth_customer_key FROM {$t}",
		"DROP TABLE {$t}",
		"ALTER TABLE {$tmp} RENAME TO {$t}",
		'CREATE UNIQUE INDEX IF NOT EXISTS si_user_pk ON ' . $t . ' (domain_id, id)',
	);
	foreach ($sqls as $sql) {
		$dbh->exec($sql);
	}
	$maxStmt = $dbh->query('SELECT COALESCE(MAX(id), 0) FROM ' . $t);
	$max     = $maxStmt ? (int) $maxStmt->fetchColumn() : 0;
	if ($max > 0) {
		$dbh->exec("DELETE FROM sqlite_sequence WHERE name = " . $dbh->quote($t));
		$dbh->exec('INSERT INTO sqlite_sequence (name, seq) VALUES (' . $dbh->quote($t) . ', ' . $max . ')');
	}
}

/**
 * Run the statements of a patch one at a time. Only the first statement of several is
 * checked (MySQL), run (SQLite) or allowed (PostgreSQL) when they are sent together.
 */
function si_run_patch_sql(string $sql): void {
	foreach (preg_split('/;\s+(?=(?:ALTER|CREATE|DELETE|DROP|INSERT|SELECT|UPDATE)\b)/', $sql) as $statement) {
		$statement = rtrim(trim($statement), ';');
		// Patch texts are prepared before any patch runs, so an earlier one may have added this already.
		if ($statement === '' || (preg_match('/^ALTER TABLE `?(\w+)`? ADD COLUMN `?(\w+)`?/', $statement, $m) && checkFieldExists($m[1], $m[2]))
			|| (preg_match('/^ALTER TABLE `?(\w+)`? ADD UNIQUE INDEX `(\w+)`/', $statement, $m) && checkMysqlIndexExists($m[1], $m[2]))
			|| (preg_match('/^ALTER TABLE `?(\w+)`? DROP INDEX `(\w+)`$/', $statement, $m) && !checkMysqlIndexExists($m[1], $m[2]))) {
			continue;
		}
		if (dbQuery($statement) === false) {
			return;
		}
	}
}

/** Patches that run a function instead of the statements in sql_patches.php. Some have an older number in their name. */
const SI_PATCH_FUNCTIONS = [
	356 => 'si_patch338_invoice_denorm_columns',
	357 => 'si_patch339_payment_denorm_columns',
	359 => 'si_patch341_invoice_denorm_indexes',
	360 => 'si_patch342_global_config',
	366 => 'si_patch379_payment_currency_denorm_columns',
	379 => 'si_patch379_backfill_preference_currency_id',
	381 => 'si_patch381_tax_id_columns',
	384 => 'si_patch384_denorm_index_id',
	385 => 'si_patch385_payment_locale_column_and_rebuild',
	386 => 'si_patch386_repair_invoices',
	387 => 'si_patch387_indexes_and_totals',
	388 => 'si_patch388_gateway_settings',
];

/** Run one patch. It is recorded as applied only if every query in it worked. */
function run_sql_patch($id, $patch) {
	global $dbh;
	global $db_server;
	$display_block = "";

	$sql = "SELECT * FROM ".TB_PREFIX."sql_patchmanager WHERE sql_patch_ref = :id" ;
	$sth = dbQuery($sql, ':id', $id);

	$escaped_id = htmlsafe($id);
	$patch_name = htmlsafe($patch['name']);
	#forget about the patch as it has already been run!!

	$patch_row=array();

	if (count($sth->fetchAll()) != 0)  {

		$patch_row['id']		= $escaped_id;
		$patch_row['name']		= $patch_name;
		$patch_row['text']		= "Skipping SQL patch $escaped_id, $patch_name as it <i>has</i> already been applied";
		$patch_row['result']	= "skip";
	}
	else {

		//patch hasn't been run
		#so run the patch
		if ($db_server === 'mysql') {
			// Old tables have zero dates, which current MySQL refuses by default.
			dbQuery("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
		}
		if ($db_server === 'pgsql' && (int) $id >= 321 && (int) $id <= 325) {
			// Older installers added settings with fixed ids, leaving the id counter behind.
			$t = TB_PREFIX . 'system_defaults';
			dbQuery("SELECT setval(pg_get_serial_sequence('{$t}', 'id'), (SELECT COALESCE(MAX(id), 0) + 1 FROM {$t}), false)");
		}
		$GLOBALS['si_last_db_error'] = null;
		try {
			$function = SI_PATCH_FUNCTIONS[(int) $id] ?? null;
			if ((int) $id === 335 && $db_server === 'sqlite') {
				si_sqlite_patch335_rebuild_si_user();
			} elseif ($function !== null) {
				$function();
			} else {
				si_run_patch_sql((string) ($patch['patch'] ?? ''));
			}
		} catch (Throwable $e) {
			$GLOBALS['si_last_db_error'] ??= $e->getMessage();
			error_log("SQL patch $id failed: " . $e->getMessage());
		}
		if ($GLOBALS['si_last_db_error'] !== null) {
			return array(
				'id'     => $escaped_id,
				'name'   => $patch_name,
				'text'   => "SQL patch $escaped_id, $patch_name could not be applied",
				'error'  => $GLOBALS['si_last_db_error'],
				'result' => 'failed',
			);
		}

		$patch_row['id']		= $escaped_id;
		$patch_row['name']		= $patch_name;
		$patch_row['text']		= "SQL patch $escaped_id, $patch_name <i>has</i> been applied to the database";
		$patch_row['result']	= "done";

		# now update the ".TB_PREFIX."sql_patchmanager table		
		$sql_update = "INSERT INTO ".TB_PREFIX."sql_patchmanager ( sql_patch_ref , sql_patch , sql_release , sql_statement ) VALUES (:id, :name, :date, :patch)";		
		dbQuery($sql_update, ':id', $id, ':name', $patch['name'], ':date', $patch['date'], ':patch', $patch['patch']);

		if($id == 126) {
			patch126();
		} 

		/*
		 * cusom_fields to new customFields patch - commented out till future
		 */
			/*
		 	elseif($id == 137) {
				convertInitCustomFields();
			}
			*/
		
	}
	return $patch_row;
}

function initialise_sql_patch() {
	global $db_server;

	// Build a portable CREATE TABLE for the patch manager
	if ($db_server == 'pgsql') {
		$sql_patch_init = "CREATE TABLE IF NOT EXISTS ".TB_PREFIX."sql_patchmanager (
			sql_id SERIAL PRIMARY KEY,
			sql_patch_ref VARCHAR(50) NOT NULL,
			sql_patch VARCHAR(255) NOT NULL,
			sql_release VARCHAR(25) NOT NULL,
			sql_statement TEXT NOT NULL
		)";
	} elseif ($db_server == 'sqlite') {
		$sql_patch_init = "CREATE TABLE IF NOT EXISTS ".TB_PREFIX."sql_patchmanager (
			sql_id INTEGER PRIMARY KEY AUTOINCREMENT,
			sql_patch_ref VARCHAR(50) NOT NULL,
			sql_patch VARCHAR(255) NOT NULL,
			sql_release VARCHAR(25) NOT NULL,
			sql_statement TEXT NOT NULL
		)";
	} else {
		// MySQL
		$sql_patch_init = "CREATE TABLE IF NOT EXISTS ".TB_PREFIX."sql_patchmanager (
			sql_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
			sql_patch_ref VARCHAR(50) NOT NULL,
			sql_patch VARCHAR(255) NOT NULL,
			sql_release VARCHAR(25) NOT NULL,
			sql_statement TEXT NOT NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
	}
	dbQuery($sql_patch_init);

	$log = "Step 2 - The SQL patch table has been created<br />";

	if ($db_server == 'mysql') {
		$sql_insert = "INSERT INTO ".TB_PREFIX."sql_patchmanager
			(sql_id, sql_patch_ref, sql_patch, sql_release, sql_statement)
			VALUES (NULL, '1', 'Create ".TB_PREFIX."sql_patchmanager table', '20060514', :patch)";
	} else {
		$sql_insert = "INSERT INTO ".TB_PREFIX."sql_patchmanager
			(sql_patch_ref, sql_patch, sql_release, sql_statement)
			VALUES ('1', 'Create ".TB_PREFIX."sql_patchmanager table', '20060514', :patch)";
	}
	dbQuery($sql_insert, ':patch', $sql_patch_init);

	$log .= "Step 3 - The SQL patch has been inserted into the SQL patch table<br />";

	return $log;
}

/**
 * Mark every patch in the $patch array as applied in sql_patchmanager.
 *
 * Called after a fresh install from structure.sql so the patch-runner page
 * never appears on first login. The schema created by structure.sql already
 * reflects the latest state, so historical migration patches must not re-run.
 */
function install_mark_all_patches_done() {
	global $patch, $db_server;

	if (empty($patch)) {
		return;
	}

	foreach ($patch as $id => $p) {
		if (check_sql_patch($id, $p['name'])) {
			continue; // already recorded
		}
		if ($db_server == 'mysql') {
			$sql = "INSERT INTO ".TB_PREFIX."sql_patchmanager
				(sql_id, sql_patch_ref, sql_patch, sql_release, sql_statement)
				VALUES (NULL, :ref, :name, :date, :sql)";
		} else {
			$sql = "INSERT INTO ".TB_PREFIX."sql_patchmanager
				(sql_patch_ref, sql_patch, sql_release, sql_statement)
				VALUES (:ref, :name, :date, :sql)";
		}
		dbQuery($sql,
			':ref',  $id,
			':name', $p['name'],
			':date', $p['date'],
			':sql',  $p['patch']
		);
	}
}

function patch126() {
	//SC: MySQL-only function, not porting to PostgreSQL
	$sql = "SELECT * FROM ".TB_PREFIX."invoice_items WHERE product_id = 0";
	$sth = dbQuery($sql);

	while($res = $sth->fetch()) {
		$sql = "INSERT INTO ".TB_PREFIX."products (id, description, unit_price, enabled, visible) 
			VALUES (NULL, :description, :gross_total, '0',  '0')";
		dbQuery($sql, ':description', $res['description'], ':total', $res['gross_total']);
		$id = lastInsertId();

		$sql = "UPDATE ".TB_PREFIX."invoice_items SET product_id = :id, unit_price = :price WHERE id = :item AND domain_id = :domain_id";

		dbQuery($sql,
			':id', $id[0],
			':price', $res['gross_total'],
			':item', $res['id'],
			':domain_id', $res['domain_id']
			);
	}
}
