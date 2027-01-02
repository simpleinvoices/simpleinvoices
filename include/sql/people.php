<?php

/** Queries for billers and customers. */

function getCustomer($id, $domain_id='') {
	return getGenericRecord('customers', $id, $domain_id);
}

function getBiller($id, $domain_id='') {
	global $LANG;
	$record = getGenericRecord('biller', $id, $domain_id);
	if (!$record) return false;
	$record = si_biller_row_decrypt_gateway_secrets($record);
	$record['wording_for_enabled'] = $record['enabled']==1?$LANG['enabled']:$LANG['disabled'];
	return $record;
}

function getBillers($domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."biller WHERE domain_id = :domain_id ORDER BY name";
	$sth  = dbQuery($sql,':domain_id',$domain_id);

	$billers = null;

	for($i=0; $biller = $sth->fetch(); $i++) {

		$biller = si_biller_row_decrypt_gateway_secrets($biller);
  		if ($biller['enabled'] == 1) {
  			$biller['enabled'] = $LANG['enabled'];
  		} else {
  			$biller['enabled'] = $LANG['disabled'];
  		}
		$billers[$i] = $biller;
	}

	return $billers;
}

function getActiveBillers($domain_id='') {
	global $db_server;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."biller WHERE enabled != 0 AND domain_id = :domain_id ORDER BY name";
	$sth = dbQuery($sql,':domain_id',$domain_id);

	$rows = $sth->fetchAll();
	foreach ($rows as $i => $row) {
		$rows[$i] = si_biller_row_decrypt_gateway_secrets($row);
	}

	return $rows;
}

/**
 * The biller form as columns and values. Secrets come out encrypted when a key is set.
 *
 * @return array<string, mixed>
 */
function billerFormValues(): array {
	$text = [
		'name', 'street_address', 'street_address2', 'city', 'state', 'zip_code', 'country',
		'phone', 'mobile_phone', 'fax', 'email', 'logo', 'footer', 'notes',
		'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4',
		'paypal_client_id', 'kofi_username', 'adyen_merchant_account', 'adyen_live_prefix',
		'paymentsgateway_api_id', 'paymentsgateway_location_id',
		'bank_account_name', 'bank_name', 'bank_swift_bic', 'bank_account_number', 'bank_routing_sort_code',
		'tax_id_name_1', 'tax_id_label_1', 'tax_id_name_2', 'tax_id_label_2', 'biller_invoice_prefix',
	];
	$switches = [
		'enabled', 'stripe_test_mode', 'paypal_test_mode', 'authorizenet_test_mode', 'eway_test_mode',
		'adyen_test_mode', 'coinbase_test_mode', 'paymentsgateway_test_mode',
	];
	$values = ['domain_id' => domain_id::get()];
	foreach ($text as $column) {
		$values[$column] = (string) ($_POST[$column] ?? '');
	}
	$values['biller_invoice_prefix'] = trim($values['biller_invoice_prefix']);
	foreach ($switches as $column) {
		$values[$column] = (int) ($_POST[$column] ?? 1);
	}
	$key = si_gateway_secrets_get_raw_key();
	foreach (si_biller_secret_field_names() as $column) {
		$values[$column] = si_gateway_secret_encrypt(trim((string) ($_POST[$column] ?? '')), $key);
	}
	return $values;
}

function insertBiller() {
	$values  = billerFormValues();
	$columns = array_keys($values);
	$args    = [];
	foreach ($values as $column => $value) {
		array_push($args, ':' . $column, $value);
	}
	return dbQuery('INSERT INTO ' . TB_PREFIX . 'biller (' . implode(', ', $columns) . ')
		VALUES (:' . implode(', :', $columns) . ')', ...$args);
}

function updateBiller() {
	$set  = [];
	$args = [':id', $_GET['id']];
	foreach (billerFormValues() as $column => $value) {
		$set[] = "$column = :$column";
		array_push($args, ':' . $column, $value);
	}
	return dbQuery('UPDATE ' . TB_PREFIX . 'biller SET ' . implode(', ', $set) . '
		WHERE id = :id AND domain_id = :domain_id', ...$args);
}

/**
 * Whether another customer in this domain already has the same name (trimmed, case-insensitive).
 *
 * @param string $name
 * @param int|null $excludeCustomerId When set, ignore this customer id (for edits).
 * @param string $domain_id
 */
function customerNameExists($name, $excludeCustomerId = null, $domain_id = '') {
	$domain_id = domain_id::get($domain_id);
	$norm = mb_strtolower(trim((string) $name), 'UTF-8');
	if ($norm === '') {
		return false;
	}
	$sql = "SELECT 1 FROM " . TB_PREFIX . "customers
		WHERE domain_id = :domain_id AND LOWER(TRIM(name)) = :norm";
	$args = [':domain_id', $domain_id, ':norm', $norm];
	if ($excludeCustomerId !== null && (int) $excludeCustomerId > 0) {
		$sql .= " AND id <> :exclude_id";
		$args[] = ':exclude_id';
		$args[] = (int) $excludeCustomerId;
	}
	$sql .= " LIMIT 1";
	$sth = dbQuery($sql, ...$args);
	return (bool) ($sth && $sth->fetch());
}

/**
 * Whether another biller in this domain already has the same name (trimmed, case-insensitive).
 *
 * @param string $name
 * @param int|null $excludeBillerId When set, ignore this biller id (for edits).
 * @param string $domain_id
 */
function billerNameExists($name, $excludeBillerId = null, $domain_id = '') {
	$domain_id = domain_id::get($domain_id);
	$norm = mb_strtolower(trim((string) $name), 'UTF-8');
	if ($norm === '') {
		return false;
	}
	$sql = "SELECT 1 FROM " . TB_PREFIX . "biller
		WHERE domain_id = :domain_id AND LOWER(TRIM(name)) = :norm";
	$args = [':domain_id', $domain_id, ':norm', $norm];
	if ($excludeBillerId !== null && (int) $excludeBillerId > 0) {
		$sql .= " AND id <> :exclude_id";
		$args[] = ':exclude_id';
		$args[] = (int) $excludeBillerId;
	}
	$sql .= " LIMIT 1";
	$sth = dbQuery($sql, ...$args);
	return (bool) ($sth && $sth->fetch());
}

function updateCustomer() {
	global $config;
	$domain_id = domain_id::get();
	$nameTrim = trim((string) ($_POST['name'] ?? ''));
	if ($nameTrim !== '' && customerNameExists($nameTrim, (int) ($_GET['id'] ?? 0), $domain_id)) {
		return false;
	}
	$sql = "UPDATE
				".TB_PREFIX."customers
			SET
				domain_id = :domain_id,
				attention = :attention,
				name = :name,
				department = :department,
				street_address = :street_address,
				street_address2 = :street_address2,
				city = :city,
				state = :state,
				zip_code = :zip_code,
				country = :country,
				phone = :phone,
				mobile_phone = :mobile_phone,
				fax = :fax,
				email = :email,
				notes = :notes,
				custom_field1 = :custom_field1,
				custom_field2 = :custom_field2,
				custom_field3 = :custom_field3,
				custom_field4 = :custom_field4,
				tax_id_name_1 = :tax_id_name_1,
				tax_id_label_1 = :tax_id_label_1,
				tax_id_name_2 = :tax_id_name_2,
				tax_id_label_2 = :tax_id_label_2,
				enabled = :enabled
			WHERE
				id = :id
			AND domain_id = :domain_id";

		return dbQuery($sql,
			':domain_id', $domain_id,
			':attention', $_POST['attention'],
			':name', $_POST['name'],
			':department', $_POST['department'],
			':street_address', $_POST['street_address'],
			':street_address2', $_POST['street_address2'],
			':city', $_POST['city'],
			':state', $_POST['state'],
			':zip_code', $_POST['zip_code'],
			':country', $_POST['country'],
			':phone', $_POST['phone'],
			':mobile_phone', $_POST['mobile_phone'],
			':fax', $_POST['fax'],
			':email', $_POST['email'],
			':notes', $_POST['notes'],
			':custom_field1', $_POST['custom_field1'],
			':custom_field2', $_POST['custom_field2'],
			':custom_field3', $_POST['custom_field3'],
			':custom_field4', $_POST['custom_field4'],
			':tax_id_name_1', $_POST['tax_id_name_1'] ?? '',
			':tax_id_label_1', $_POST['tax_id_label_1'] ?? '',
			':tax_id_name_2', $_POST['tax_id_name_2'] ?? '',
			':tax_id_label_2', $_POST['tax_id_label_2'] ?? '',
			':enabled', $_POST['enabled'],
			':id', $_GET['id']
		);
}

function insertCustomer() {
    global $config;
	$domain_id = domain_id::get();
	$nameTrim = trim((string) ($_POST['name'] ?? ''));
	if ($nameTrim !== '' && customerNameExists($nameTrim, null, $domain_id)) {
		return false;
	}

	$sql = "INSERT INTO
			".TB_PREFIX."customers
			(
				domain_id, attention, name, department, street_address, street_address2,
				city, state, zip_code, country, phone, mobile_phone,
				fax, email, notes,
				custom_field1, custom_field2,
				custom_field3, custom_field4,
				tax_id_name_1, tax_id_label_1, tax_id_name_2, tax_id_label_2,
				enabled
			)
			VALUES
			(
				:domain_id ,:attention, :name, :department, :street_address, :street_address2,
				:city, :state, :zip_code, :country, :phone, :mobile_phone,
				:fax, :email, :notes,
				:custom_field1, :custom_field2,
				:custom_field3, :custom_field4,
				:tax_id_name_1, :tax_id_label_1, :tax_id_name_2, :tax_id_label_2,
				:enabled
			)";

	return dbQuery($sql,
		':attention',     $_POST['attention']      ?? '',
		':name',          $_POST['name']           ?? '',
		':department',    $_POST['department']     ?? '',
		':street_address',  $_POST['street_address']  ?? '',
		':street_address2', $_POST['street_address2'] ?? '',
		':city',          $_POST['city']           ?? '',
		':state',         $_POST['state']          ?? '',
		':zip_code',      $_POST['zip_code']       ?? '',
		':country',       $_POST['country']        ?? '',
		':phone',         $_POST['phone']          ?? '',
		':mobile_phone',  $_POST['mobile_phone']   ?? '',
		':fax',           $_POST['fax']            ?? '',
		':email',         $_POST['email']          ?? '',
		':notes',         $_POST['notes']          ?? '',
		':custom_field1', $_POST['custom_field1']  ?? '',
		':custom_field2', $_POST['custom_field2']  ?? '',
		':custom_field3', $_POST['custom_field3']  ?? '',
		':custom_field4', $_POST['custom_field4']  ?? '',
		':tax_id_name_1', $_POST['tax_id_name_1']  ?? '',
		':tax_id_label_1', $_POST['tax_id_label_1'] ?? '',
		':tax_id_name_2', $_POST['tax_id_name_2']  ?? '',
		':tax_id_label_2', $_POST['tax_id_label_2'] ?? '',
		':enabled',       $_POST['enabled']        ?? '',
		':domain_id',     $domain_id
		);

}

function searchCustomers($search) {
	global $db_server;
	$domain_id = domain_id::get();

	$sql = "SELECT * FROM ".TB_PREFIX."customers WHERE domain_id = :domain_id AND name LIKE :search";
	if ($db_server == 'pgsql') {
		$sql = "SELECT * FROM ".TB_PREFIX."customers WHERE domain_id = :domain_id AND  name ILIKE :search";
	}
	$sth = dbQuery($sql, ':domain_id',$domain_id, ':search', "%$search%");

	$customers = array();

	for ($i = 0; $customer = $sth->fetch(); $i++) {
		$customers[$i] = $customer;
	}

	return $customers;
}

function getCustomers($domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$totals = [];
	$sth = dbQuery("SELECT customer_id, SUM(denorm_invoice_total) AS total, SUM(denorm_amount_paid) AS paid
		FROM ".TB_PREFIX."invoices WHERE domain_id = :domain_id GROUP BY customer_id", ':domain_id', $domain_id);
	while ($row = $sth->fetch()) {
		$totals[$row['customer_id']] = $row;
	}

	$customers = null;
	$sth = dbQuery("SELECT * FROM ".TB_PREFIX."customers WHERE domain_id = :domain_id", ':domain_id', $domain_id);
	while ($customer = $sth->fetch()) {
		$customer['enabled'] = $customer['enabled'] == 1 ? $LANG['enabled'] : $LANG['disabled'];
		$customer['total'] = $totals[$customer['id']]['total'] ?? 0;
		$customer['paid'] = $totals[$customer['id']]['paid'] ?? 0;
		$customer['owing'] = $customer['total'] - $customer['paid'];
		$customers[] = $customer;
	}

	return $customers;
}

function getActiveCustomers($domain_id='') {
	global $LANG;
	global $db_server;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."customers WHERE enabled != 0 and domain_id = :domain_id ORDER BY name";
	$sth = dbQuery($sql,':domain_id', $domain_id);

	return $sth->fetchAll();
}
