<?php

require_once __DIR__ . '/gateway_secrets_crypto.php';
require_once __DIR__ . '/sql/patches.php';
require_once __DIR__ . '/sql/invoices.php';
require_once __DIR__ . '/sql/people.php';
require_once __DIR__ . '/sql/products.php';
require_once __DIR__ . '/sql/payments.php';
require_once __DIR__ . '/sql/settings.php';
require_once __DIR__ . '/pdf.php';
require_once __DIR__ . '/url.php';

$dbh = db_connector();

// Cannot redfine LOGGING (withour PHP PECL runkit extension) since already true in define.php
// Ref: http://php.net/manual/en/function.runkit-method-redefine.php
// Hence take from system_defaults into new variable
// Initialise so that while it is being evaluated, it prevents logging
$can_log = false;
$can_chk_log = (LOGGING && (isset($auth_session->id) && $auth_session->id > 0) && getDefaultLoggingStatus());
$can_log = $can_chk_log;
unset($can_chk_log);

function db_connector() {

	global $config;
	/*
	* strip the pdo_ section from the adapter
	*/
	$pdoAdapter = substr($config->database->adapter, 4);

	if(!defined('PDO::MYSQL_ATTR_INIT_COMMAND') AND $pdoAdapter == "mysql" AND $config->database->utf8 == true)
	{
        simpleInvoicesError("PDO::mysql_attr");
	}

	try
	{

		switch ($pdoAdapter)
		{

		    case "pgsql":
		    	$port = !empty($config->database->params->port) ? ';port='.$config->database->params->port : '';
		    	$connlink = new PDO(
					'pgsql:host='.$config->database->params->host.$port.';dbname='.$config->database->params->dbname,
					$config->database->params->username,
					$config->database->params->password
				);
				$connlink->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		    	break;

		    case "sqlite":
		    	$dsn = $config->database->params->dbname;
		    	if ($dsn !== ':memory:' && (strlen($dsn) === 0 || $dsn[0] !== '/')) {
		    		$base = preg_replace('/\.sqlite$/', '', $dsn);
		    		$dir  = realpath('.') . '/databases/sqlite';
		    		if (!is_dir($dir)) {
		    			mkdir($dir, 0755, true);
		    		}
		    		$dsn = $dir . '/' . $base . '.sqlite';
		    	}
		    	$connlink = new PDO('sqlite:' . $dsn);
				$connlink->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
				$connlink->exec('PRAGMA journal_mode=WAL');
				$connlink->exec('PRAGMA foreign_keys=ON');
				break;

		    case "mysql":
                switch ($config->database->utf8)
                {
                    case true:

        			   	$connlink = new PDO(
        					'mysql:host='.$config->database->params->host.';port='.$config->database->params->port.';dbname='.$config->database->params->dbname, $config->database->params->username, $config->database->params->password,  array( PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8;")
        				);
        				$connlink->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		        		break;

        		    case false:
		            default:
        		    	$connlink = new PDO(
        					'mysql:host='.$config->database->params->host.';port='.$config->database->params->port.';dbname='.$config->database->params->dbname,	$config->database->params->username, $config->database->params->password
		        		);
    				break;
                }
    	    	break;

		}

	}
	catch( PDOException $exception )
	{
		simpleInvoicesError("dbConnection",$exception->getMessage());
		die($exception->getMessage());
	}

	return $connlink;
}

function mysqlQuery($sqlQuery) {
	dbQuery($sqlQuery);
}

/*
 * dbQuery is a variadic function that, in its simplest case, functions as the
 * old mysqlQuery does.  The added complexity comes in that it also handles
 * named parameters to the queries.
 *
 * Examples:
 *  $sth = dbQuery('SELECT b.id, b.name FROM si_biller b WHERE b.enabled');
 *  $tth = dbQuery('SELECT c.name FROM si_customers c WHERE c.id = :id',
 *                 ':id', $id);
 */

function dbQuery($sqlQuery) {
	global $dbh;
	$argc = func_num_args();
	$binds = func_get_args();
	$sth = false;
	// PDO SQL Preparation
	$sth = $dbh->prepare($sqlQuery);
	if ($argc > 1) {
		array_shift($binds);
		for ($i = 0; $i < count($binds); $i++) {
			$sth->bindValue($binds[$i], $binds[++$i]);
		}
	}
	/*
	// PDO Execution
	if($sth && $sth->execute()) {
		//dbLogger($sqlQuery);
	} else {
		echo "Dude, what happened to your query?:<br /><br /> ".htmlsafe($sqlQuery)."<br />".htmlsafe(end($sth->errorInfo()));
	// Earlier implementation did not return the $sth on error
	}
// $sth now has the PDO object or false on error.
	*/
	try {
		$sth->execute();
		if (preg_match('/^\s*(CREATE|DROP|ALTER|RENAME)\b|^\s*(INSERT|UPDATE|DELETE|REPLACE)\b.*(system_defaults|extensions|sql_patchmanager)/is', $sqlQuery)) {
			si_request_cache_clear();
		}
		dbLogger($sqlQuery);
	} catch(Exception $e){
		// SQL text and driver errors can contain schema details and user data. Keep
		// diagnostics in the server log instead of returning them to the browser.
		error_log('Database query failed: ' . $e->getMessage() . ' [query: ' . $sqlQuery . ']');
		$GLOBALS['si_last_db_error'] = $e->getMessage();
		return false;
	}

	return $sth;
	//$sth = null;
}

/**
 * Start a transaction, unless one is already open.
 *
 * @return bool pass this to si_finish()
 */
function si_begin(): bool {
	global $dbh, $db_server;
	if ($dbh->inTransaction()) {
		return false;
	}
	$GLOBALS['si_last_db_error'] = null;
	$dbh->beginTransaction();
	$GLOBALS['si_log_queue'] = [];
	if ($db_server === 'sqlite') {
		// Take the write lock now. SQLite refuses to take it later if another request wrote in between.
		$dbh->exec('UPDATE ' . TB_PREFIX . 'index SET id = id WHERE 1 = 0');
	}
	return true;
}

/**
 * Save the transaction, or undo all of it if $ok is false or any query in it failed.
 */
function si_finish(bool $started, bool $ok = true): bool {
	global $dbh;
	if (!$started) {
		return $ok;
	}
	$ok = $ok && $GLOBALS['si_last_db_error'] === null;
	try {
		if ($ok) {
			$dbh->commit();
		} elseif ($dbh->inTransaction()) {
			$dbh->rollBack();
		}
	} catch (Throwable $e) {
		error_log('Database transaction failed: ' . $e->getMessage());
		$ok = false;
	}
	$log = $GLOBALS['si_log_queue'] ?? [];
	unset($GLOBALS['si_log_queue']);
	foreach ($ok ? $log : [] as $row) {
		si_write_log_row($row);
	}
	return $ok;
}

/** Log on a separate connection, so that it does not change lastInsertId(). */
function si_write_log_row(array $row): void {
	static $log_dbh = null;
	$log_dbh ??= db_connector();
	$log_dbh->prepare('INSERT INTO ' . TB_PREFIX . 'log (domain_id, timestamp, userid, sqlquerie, last_id) VALUES (?, CURRENT_TIMESTAMP, ?, ?, ?)')->execute($row);
}

/** Settings and table checks are read many times per page, so keep them until one changes. */
function si_request_cache_clear(): void {
	$GLOBALS['si_request_cache'] = [];
}

/** SQL for a case-insensitive search. PostgreSQL's LIKE is case-sensitive and only works on text. */
function si_sql_search(string $column, string $param = ':query'): string {
	global $db_server;
	return $db_server === 'pgsql' ? "CAST($column AS TEXT) ILIKE $param" : "$column LIKE $param";
}

// Used for logging all queries
function dbLogger($sqlQuery) {
// For PDO it gives only the skeleton sql before merging with data

	global $dbh;
	global $auth_session;
	global $can_log;

	$userid = $auth_session->id;
	if($can_log
		&& (preg_match('/^\s*select/iD',$sqlQuery) == 0)
		&& (preg_match('/^\s*show\s*tables\s*like/iD',$sqlQuery) == 0)
	   ) {
		// Only log queries that could result in data/database  modification

		$last = null;
		$sql = "INSERT INTO ".TB_PREFIX."log (domain_id, timestamp, userid, sqlquerie, last_id) VALUES (?, CURRENT_TIMESTAMP , ?, ?, ?)";

		/* SC: Check for the patch manager patch loader.  If a
		 *     patch is being run, avoid $log_dbh due to the
		 *     risk of deadlock.
		 */
		$call_stack = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
		//SC: XXX Change the number back to 1 if returned to directly
		//    within dbQuery.  The joys of dealing with the call stack.

		if ($call_stack[2]['function'] == 'run_sql_patch') {
		/* Running the patch manager, avoid deadlock */
			$dbh->prepare($sql)->execute(array($auth_session->domain_id, $userid, trim($sqlQuery), $last));
			return;
		}
		if (preg_match('/^\s*(update|insert)/i', $sqlQuery)) {
			$last = lastInsertId();
		}
		$row = array($auth_session->domain_id, $userid, trim($sqlQuery), $last);
		if (isset($GLOBALS['si_log_queue'])) {
			$GLOBALS['si_log_queue'][] = $row; // written by si_finish()
		} else {
			si_write_log_row($row);
		}
	}
}

/*
 * lastInsertId returns the id of the most recently inserted row by the session
 * used by $dbh whose id was created by AUTO_INCREMENT (MySQL) or a sequence
 * (PostgreSQL).  This is a convenience function to handle the backend-
 * specific details so you don't have to.
 *
 */
function lastInsertId() {
	global $config;
	global $dbh;
	$pdoAdapter = substr($config->database->adapter, 4);

	if ($pdoAdapter == 'pgsql') {
		$sth = $dbh->prepare('SELECT lastval()');
		$sth->execute();
		return $sth->fetchColumn();
	} elseif ($pdoAdapter == 'sqlite') {
		return $dbh->lastInsertId();
	} else {
		// MySQL
		$sth = $dbh->prepare('SELECT last_insert_id()');
		$sth->execute();
		return $sth->fetchColumn();
	}
}

/*
 * _invoice_check_fk performs some manual FK checks on tables that the invoice
 *     table refers to.   Under normal conditions, this function will return
 *     true.  Returning false indicates that if the INSERT or UPDATE were to
 *     proceed, bad data could be written to the database.
 */

// In every instance of insertion into / updation  of the invoice table, we only pick from dropdown boxes which are sourced from the respective lookup tables.
// Hence is this function necessary to be used at all?

function getGenericRecord($table, $id, $domain_id='', $id_field='id') {

	$domain_id = domain_id::get($domain_id);

	$record_sql = "SELECT * FROM ".TB_PREFIX."$table WHERE $id_field = :id AND domain_id = :domain_id";
	$sth = dbQuery($record_sql, ':id', $id, ':domain_id',$domain_id);
	return $sth->fetch();
}

/**
 * Text form of an integer column, for comparing it with a text column such as
 * si_system_defaults.value. PostgreSQL does not convert between the two itself.
 */
function si_sql_text(string $column): string {
	global $db_server;
	return $db_server === 'pgsql' ? "CAST($column AS TEXT)" : $column;
}

//ensure we have a time, else add the current time to the date (to be sure invoices can be sorted by 'date desc')	
function SqlDateWithTime($in_date){
	list($date,$time)=explode(' ', $in_date);
	if(!$time or $time == '00:00:00'){
		$time=date('H:i:s');
	}
	$out_date="$date $time";
	return $out_date;
}

/*
 * delete attempts to delete rows from the database.  This function currently
 * allows for the deletion of invoices, invoice_items, and products entries,
 * all other $module values will fail.  $idField is also checked on a per-table
 * basis, i.e. invoice_items can be either "id" or "invoice_id" while products
 * can only be "id".
 *
 * Invalid $module or $idFields values return false, as do calls that would fail
 * foreign key checks.  Otherwise, the value returned by dbQuery's deletion
 * attempt is returned.
 */

function delete($module, $idField, $id, $domain_id='') {
	global $dbh;
	global $logger;
    $domain_id = domain_id::get($domain_id);

	$has_domain_id = false;

	$lctable = strtolower($module);
	$s_idField = ''; // Presetting the whitelisted column to fail 

	/*
	 * SC: $valid_tables contains the base names of all tables that can
	 *     have rows deleted using this function.  This is used for
	 *     whitelisting deletion targets.
	 */
	$valid_tables = array('invoices', 'invoice_items', 'invoice_item_tax', 'products');

	if (in_array($lctable, $valid_tables)) {
		// A quick once-over on the dependencies of the possible tables
		if ($lctable == 'invoice_item_tax') 
        {
			// Not required by any FK relationships
			if (!in_array($idField, array('invoice_item_id'))) {
				// Fail, invalid identity field
				return false;
			} else {
				$s_idField = $idField;
			}
        } elseif ($lctable == 'invoice_items') {
			// Not required by any FK relationships
			if (!in_array($idField, array('id', 'invoice_id'))) {
				// Fail, invalid identity field
				return false;
			} else {
				$s_idField = $idField;
			}
		} elseif ($lctable == 'products') {
			$has_domain_id = true;
			// Check for use of product
			$sth = $dbh->prepare('SELECT count(*)
				FROM '.TB_PREFIX.'invoice_items
				WHERE product_id = :id AND domain_id = :domain_id');
			$sth->execute(array(':id' => $id, ':domain_id' => $domain_id));
			if ($sth->fetchColumn() != 0) {
				// Fail, product still in use
				return false;
			}
			$sth = null;

			if (!in_array($idField, array('id'))) {
				// Fail, invalid identity field
				return false;
			} else {
				$s_idField = $idField;
			}
		} elseif ($lctable == 'invoices') {
			$has_domain_id = true;
			// Check for existant payments and line items
			$sth = $dbh->prepare('SELECT count(*) FROM (
				SELECT id FROM '.TB_PREFIX.'invoice_items
				WHERE invoice_id = :id AND domain_id = :domain_id
				UNION ALL
				SELECT id FROM '.TB_PREFIX.'payment
				WHERE ac_inv_id = :id2 AND domain_id = :domain_id2) x');
			$sth->execute(array(':id' => $id, ':domain_id' => $domain_id, ':id2' => $id, ':domain_id2' => $domain_id));
			if ($sth->fetchColumn() != 0) {
				// Fail, line items or payments still exist
				return false;
			}
			$sth = null;

			//SC: Later, may accept other values for $idField
			if (!in_array($idField, array('id'))) {
				// Fail, invalid identity field
				return false;
			} else {
				$s_idField = $idField;
			}
		} else {
			// Fail, no checks for this table exist yet
			return false;
		}
	} else {
		// Fail, invalid table name
		return false;
	}

	if ($s_idField == '') {
		// Fail, column whitelisting not performed
		return false;
	}

	// Tablename and column both pass whitelisting and FK checks
	$sql = "DELETE FROM ".TB_PREFIX."$module WHERE $s_idField = :id";
	if ($has_domain_id) $sql .= " AND domain_id = :domain_id";
    $logger->log("Item deleted: ".$sql, LegacyLogger::INFO);
	if ($has_domain_id) 
		return dbQuery($sql, ':id', $id, ':domain_id',$domain_id);
	else
		return dbQuery($sql, ':id', $id);
}

/**
* Function: show_custom_field
* 
* If a custom field has been defined then show it in the add,edit, or view invoice screen. This is used for the Invoice Custom Fields - may be used for the others as wll based on the situation
*
* Parameters:
* custom_field		- the db name of the custom field ie invoice_cf1
* custom_field_value	- the value of this custom field for a given invoice
* permission		- the permission level - ie. in a print view its gets a read level, in an edit or add screen its write leve
* css_class_tr		- the css class the the table row (tr)
* css_class1		- the css class of the first td
* css_class2		- the css class of the second td
* td_col_span		- the column span of the right td
* seperator		- used in the print view ie. adding a : between the 2 values
*
* Returns:
* Depending on the permission passed, either a formatted input box and the label of the custom field or a table row and data
**/

