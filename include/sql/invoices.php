<?php

/** Queries for invoices, their lines, taxes and totals. */

function _invoice_check_fk($biller, $customer, $type, $preference) {
	global $dbh;
	$domain_id = domain_id::get();

	//Check biller
	$sth = $dbh->prepare('SELECT count(id) FROM '.TB_PREFIX.'biller WHERE id = :id AND domain_id = :domain_id');
	$sth->execute(array(':id' => $biller, ':domain_id' => $domain_id));
	if ($sth->fetchColumn() == 0) { return false; }
	//Check customer
	$sth = $dbh->prepare('SELECT count(id) FROM '.TB_PREFIX.'customers WHERE id = :id AND domain_id = :domain_id');
	$sth->execute(array(':id' => $customer, ':domain_id' => $domain_id));
	if ($sth->fetchColumn() == 0) { return false; }
	//Check invoice type
	$sth = $dbh->prepare('SELECT count(inv_ty_id) FROM '.TB_PREFIX.'invoice_type WHERE inv_ty_id = :id');
	$sth->execute(array(':id' => $type));
	if ($sth->fetchColumn() == 0) { return false; }
	//Check preferences
	$sth = $dbh->prepare('SELECT count(pref_id) FROM '.TB_PREFIX.'preferences WHERE pref_id = :id AND domain_id = :domain_id');
	$sth->execute(array(':id' => $preference, ':domain_id' => $domain_id));
	if ($sth->fetchColumn() == 0) { return false; }

	//All good
	return true;
}

/*
 * _invoice_items_check_fk performs some manual FK checks on tables that the
 *     invoice items table refers to.   Under normal conditions, this function
 *     will return true.  Returning false indicates that if the INSERT or
 *     UPDATE were to proceed, bad data could be written to the database.
 */
function _invoice_items_check_fk($invoice, $product, $tax, $update) {
	global $dbh;
	$domain_id = domain_id::get();

	//Check invoice
	if (is_null($update) || !is_null($invoice)) {
		$sth = $dbh->prepare('SELECT count(id) FROM '.TB_PREFIX.'invoices WHERE id = :id AND domain_id = :domain_id');
		$sth->execute(array(':id' => $invoice, ':domain_id' => $domain_id));
		if ($sth->fetchColumn() == 0) { return false; }
	}
	//Check product
	$sth = $dbh->prepare('SELECT count(id) FROM '.TB_PREFIX.'products WHERE id = :id AND domain_id = :domain_id');
	$sth->execute(array(':id' => $product, ':domain_id' => $domain_id));
	if ($sth->fetchColumn() == 0) { return false; }
	//Check tax id (line items may legally have no per-line tax)
	if ($tax !== null && $tax !== '') {
		$sth = $dbh->prepare('SELECT count(tax_id) FROM '.TB_PREFIX.'tax WHERE tax_id = :id AND domain_id = :domain_id');
		$sth->execute(array(':id' => $tax, ':domain_id' => $domain_id));
		if ($sth->fetchColumn() == 0) { return false; }
	}

	//All good
	return true;
}

function getInvoiceTotal($invoice_id, $domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$sql ="SELECT SUM(total) AS total FROM ".TB_PREFIX."invoice_items WHERE invoice_id =  :invoice_id AND domain_id = :domain_id";
	$sth = dbQuery($sql, ':invoice_id', $invoice_id,':domain_id', $domain_id);
	$res = $sth->fetch();
	return $res['total'];
}

function getInvoice($id, $domain_id='') {
	global $config;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."invoices WHERE id =  :id AND domain_id =  :domain_id";

	$sth  = dbQuery($sql, ':id', $id, ':domain_id', $domain_id);

	$invoice = $sth->fetch();

	if (!$invoice) return false;

	$invoice['calc_date'] = date('Y-m-d', strtotime( $invoice['date'] ) );
	$invoice['date'] = siLocal::date( $invoice['date'] );

	$rawDue = $invoice['due_date'] ?? null;
	$invoice['calc_due_date'] = (!empty($rawDue) && $rawDue !== '0000-00-00') ? date('Y-m-d', strtotime($rawDue)) : '';
	if ($invoice['calc_due_date'] !== '') {
		$invoice['due_date'] = siLocal::date($rawDue);
	} else {
		$invoice['due_date'] = '';
	}
	$invoice['payment_term_label'] = '';
	$invoice['payment_term_code'] = '';
	if (!empty($invoice['payment_term_id'])) {
		$pt = getPaymentTerm($invoice['payment_term_id'], $domain_id);
		if ($pt) {
			$invoice['payment_term_label'] = $pt['term_label'];
			$invoice['payment_term_code'] = $pt['term_code'] ?? '';
		}
	}

	$invoice['total'] = getInvoiceTotal($invoice['id']);

	$invoiceobj = new invoice();
	$invoiceobj->domain_id = $domain_id;
	$invoice['gross'] = $invoiceobj->getInvoiceGross($invoice['id']);

	$invoice['paid'] = calc_invoice_paid($invoice['id']);
	$invoice['owing'] = $invoice['total'] - $invoice['paid'];

	#invoice total tax
	$sql ="SELECT SUM(tax_amount) AS total_tax, SUM(total) AS total FROM ".TB_PREFIX."invoice_items WHERE invoice_id =  :id AND domain_id =  :domain_id";
	$sth = dbQuery($sql, ':id', $id, ':domain_id', $domain_id);
	$result = $sth->fetch();
	//$invoice['total'] = number_format($result['total'],2);
	$invoice['total_tax'] = $result['total_tax'];

	$invoice['tax_grouped'] = taxesGroupedForInvoice($id);
	$invoice['index_name'] = $invoice['denorm_index_name'] ?? '';
	return $invoice;
}

/*
Function: taxesGroupedForInvoice
Purpose: to show a nice summary of total $ for tax for an invoice
*/
function numberOfTaxesForInvoice($invoice_id, $domain_id='')
{
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT
				DISTINCT tax.tax_id
			FROM
				".TB_PREFIX."invoice_item_tax item_tax,
				".TB_PREFIX."invoice_items item,
				".TB_PREFIX."tax tax
			WHERE
				item.id = item_tax.invoice_item_id
			AND tax.tax_id = item_tax.tax_id
			AND tax.domain_id = item.domain_id
			AND item.invoice_id = :invoice_id
			AND tax.domain_id = :domain_id
			GROUP BY
				tax.tax_id;";
	$sth = dbQuery($sql, ':invoice_id', $invoice_id, ':domain_id', $domain_id);
	$result = count($sth->fetchAll());

	return $result;

}

/*
Function: taxesGroupedForInvoice
Purpose: to show a nice summary of total $ for tax for an invoice
*/
function taxesGroupedForInvoice($invoice_id, $domain_id='')
{
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT
				tax.tax_description as tax_name,
				SUM(item_tax.tax_amount) as tax_amount,
				MAX(item_tax.tax_rate) as tax_rate,
				count(*) as count
			FROM
				".TB_PREFIX."invoice_item_tax item_tax,
				".TB_PREFIX."invoice_items item,
				".TB_PREFIX."tax tax
			WHERE
				item.id = item_tax.invoice_item_id
			AND tax.tax_id = item_tax.tax_id
			AND tax.domain_id = item.domain_id
			AND item.invoice_id = :invoice_id
			AND tax.domain_id = :domain_id
			GROUP BY
				tax.tax_id, tax.tax_description;";
	$sth = dbQuery($sql, ':invoice_id', $invoice_id, ':domain_id', $domain_id);
	$result = $sth->fetchAll();

	return $result;

}

/*
Function: taxesGroupedForInvoiceItem
Purpose: to show a nice summary of total $ for tax for an invoice item - used for invoice editing
*/
function taxesGroupedForInvoiceItem($invoice_item_id, $domain_id='')
{
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT
				item_tax.id as row_id,
				tax.tax_description as tax_name,
				tax.tax_id as tax_id
			FROM
				".TB_PREFIX."invoice_item_tax item_tax,
				".TB_PREFIX."tax tax
			WHERE
				item_tax.invoice_item_id = :invoice_item_id
			AND tax.tax_id = item_tax.tax_id
			AND tax.domain_id = :domain_id
			ORDER BY
				row_id ASC;";
	$sth = dbQuery($sql, ':invoice_item_id', $invoice_item_id, ':domain_id', $domain_id);
	$result = $sth->fetchAll();

	return $result;

}

function getInvoiceType($id) {

	$sql = "SELECT * FROM ".TB_PREFIX."invoice_type WHERE inv_ty_id = :id";
	$sth = dbQuery($sql, ':id', $id);
	return $sth->fetch();
}

function getCustomerInvoices($id, $domain_id='') {
	global $config;
	$domain_id = domain_id::get($domain_id);

// tested for MySQL	
	$sql = "SELECT	
		iv.id, 
		iv.index_id, 
		iv.date, 
		iv.type_id, 
		iv.denorm_invoice_total AS total,
		iv.denorm_amount_paid AS paid,
		iv.denorm_amount_owing AS owing,
		iv.denorm_index_name AS index_name,
		pr.status,
		pr.pref_inv_wording
	FROM 
		" . TB_PREFIX . "invoices iv
		LEFT JOIN ".TB_PREFIX."preferences pr ON (pr.pref_id = iv.preference_id AND pr.domain_id = iv.domain_id)
	WHERE 
		iv.customer_id = :id
	AND iv.domain_id = :domain_id
	ORDER BY 
		iv.id DESC;";	

	$sth = dbQuery($sql, ':id', $id, ':domain_id', $domain_id);

	$invoices = null;
	while ($invoice = $sth->fetch()) {
		$invoice['calc_date'] = date( 'Y-m-d', strtotime( $invoice['date'] ) );
		$invoice['date'] = siLocal::date( $invoice['date'] );
		$invoices[] = $invoice;
	}
	return $invoices;

}

function insertInvoice($type, $domain_id='') {
	if (!class_exists('CurrencySignHelper')) {
		require_once dirname(__DIR__) . '/class/CurrencySignHelper.php';
	}
	require_once dirname(__DIR__) . '/class/PaymentTermCalculator.php';
	require_once dirname(__DIR__) . '/class/siCurrencies.php';
	global $db_server;
	$domain_id = domain_id::get($domain_id);

	if ($db_server == 'mysql' && !_invoice_check_fk(
		$_POST['biller_id'], $_POST['customer_id'],
		$type, $_POST['preference_id'])) {
		return null;
	}

	$pref_group=getPreference($_POST['preference_id'], $domain_id);

	// Snapshot currency from preference; allow override from POST (JS pre-populated fields).
	// Always store the decoded display form (€ not &#8364;) so JS comparisons work consistently.
	$currency_sign = CurrencySignHelper::forDisplay($_POST['currency_sign'] ?? $pref_group['currency_sign'] ?? '');
	$currency_code = trim($_POST['currency_code'] ?? $pref_group['currency_code'] ?? '');

	// Resolve currency_id: user selection (POST) > lookup by sign+code > preference fallback
	$currency_id = !empty($_POST['currency_id']) ? (int) $_POST['currency_id'] : null;
	if (!$currency_id && ($currency_code !== '' || $currency_sign !== '')) {
		$currRow = siCurrencies::findByCode($domain_id, $currency_code ?: '')
			?: siCurrencies::findBySign($domain_id, $currency_sign);
		if ($currRow) {
			$currency_id = (int) $currRow['id'];
		}
	}
	if (!$currency_id && !empty($pref_group['currency_id'])) {
		$currRow = siCurrencies::getById((int) $pref_group['currency_id'], $domain_id);
		if ($currRow) {
			$currency_id = (int) $currRow['id'];
		}
	}

	// Position is managed by si_currency (via currency_id) first, then preference fallback
	$currency_position = '';
	if ($currency_id > 0) {
		$currRow = siCurrencies::getById($currency_id, $domain_id);
		if ($currRow) {
			$currency_position = $currRow['currency_position'] ?? '';
		}
	}
	if ($currency_position !== 'left' && $currency_position !== 'right') {
		$currency_position = trim($pref_group['currency_position'] ?? '');
	}
	if ($currency_position !== 'left' && $currency_position !== 'right') {
		$currency_position = CurrencySignHelper::defaultPositionForSign($currency_sign, $currency_code);
	}

	if (!$currency_id && ($currency_sign !== '' || $currency_code !== '')) {
		$currRow = siCurrencies::findOrCreate($domain_id, $currency_sign, $currency_code, $currency_position);
		if ($currRow) {
			$currency_id = (int) $currRow['id'];
		}
	}

	// Denormalise currency_code and currency_locale from preference
	if ($currency_id > 0 && ($currency_code === '')) {
		$tmpCur = siCurrencies::getById($currency_id, $domain_id);
		if ($tmpCur) {
			$currency_code = $tmpCur['currency_code'] ?? '';
		}
	}
	$currency_locale = trim($pref_group['locale'] ?? '');

	$clean_date = SqlDateWithTime($_POST['date']);
	$ptId = isset($_POST['payment_term_id']) ? (int)$_POST['payment_term_id'] : 0;
	$termRow = ($ptId > 0) ? getPaymentTerm($ptId, $domain_id) : false;
	$paymentTermId = null;
	$dueDateSql = null;
	if ($termRow) {
		$paymentTermId = (int)$termRow['term_id'];
		$invYmd = substr($clean_date, 0, 10);
		$dueDateSql = PaymentTermCalculator::dueDateFromTerm($invYmd, $termRow);
	}

	if ($db_server == 'pgsql' || $db_server == 'sqlite') {
		// pgsql/sqlite: omit id column so the sequence/AUTOINCREMENT generates it
		$sql = "INSERT INTO ".TB_PREFIX."invoices (
				index_id, domain_id, biller_id, customer_id,
				type_id, preference_id, date, note,
				custom_field1, custom_field2, custom_field3, custom_field4,
				currency_sign, denorm_currency_code, denorm_currency_locale,
				currency_id,
				payment_term_id, due_date
			) VALUES (
				:index_id, :domain_id, :biller_id, :customer_id,
				:type, :preference_id, :date, :note,
				:customField1, :customField2, :customField3, :customField4,
				:currency_sign, :currency_code, :currency_locale,
				:currency_id,
				:payment_term_id, :due_date
			)";
	} else {
		// MySQL: explicit NULL triggers AUTO_INCREMENT
		$sql = "INSERT INTO ".TB_PREFIX."invoices (
				id, index_id, domain_id, biller_id, customer_id,
				type_id, preference_id, date, note,
				custom_field1, custom_field2, custom_field3, custom_field4,
				currency_sign, denorm_currency_code, denorm_currency_locale,
				currency_id,
				payment_term_id, due_date
			) VALUES (
				NULL, :index_id, :domain_id, :biller_id, :customer_id,
				:type, :preference_id, :date, :note,
				:customField1, :customField2, :customField3, :customField4,
				:currency_sign, :currency_code, :currency_locale,
				:currency_id,
				:payment_term_id, :due_date
			)";
	}

	// Claims the number, so call this inside a transaction.
	$index_id = index::increment('invoice', $pref_group['index_group'], $domain_id);

	$sth= dbQuery($sql,
		#':index_id', index::next('invoice',$pref_group['index_group'], $domain_id,$_POST['biller_id']),
		':index_id',		$index_id,
		':domain_id',		$domain_id,
		':biller_id',		$_POST['biller_id'],
		':customer_id', 	$_POST['customer_id'],
		':type', 			$type,
		':preference_id',	$_POST['preference_id'],
		':date', 			$clean_date,
		':note', 			trim($_POST['note']),
		':customField1',	$_POST['customField1'],
		':customField2',	$_POST['customField2'],
		':customField3',	$_POST['customField3'],
		':customField4',	$_POST['customField4'],
		':currency_sign',	$currency_sign,
		':currency_code',	$currency_code,
		':currency_locale',	$currency_locale,
		':currency_id',		$currency_id,
		':payment_term_id',	$paymentTermId,
		':due_date',		$dueDateSql
		);

    return $sth;
}

function updateInvoice($invoice_id, $domain_id='') {
	if (!class_exists('CurrencySignHelper')) {
		require_once dirname(__DIR__) . '/class/CurrencySignHelper.php';
	}
	require_once dirname(__DIR__) . '/class/PaymentTermCalculator.php';
//  global $logger;
    global $db_server;
    $domain_id = domain_id::get($domain_id);

	$invoiceobj = new invoice();
    $current_invoice = $invoiceobj->select($invoice_id, $domain_id);
    $current_pref_group = getPreference($current_invoice['preference_id'], $domain_id);

    $new_pref_group=getPreference($_POST['preference_id'], $domain_id);

    $index_id = $current_invoice['index_id'];

//	$logger->log('Curent Index Group: '.$description, LegacyLogger::INFO);
//	$logger->log('Description: '.$description, LegacyLogger::INFO);

    if ($current_pref_group['index_group'] != $new_pref_group['index_group'])
    {
        $index_id = index::increment('invoice',$new_pref_group['index_group']);
    }

	// Invoice type for FK check (insertInvoice receives $type as a parameter; here use POST or existing row)
	$invoice_type = $_POST['type'] ?? $current_invoice['type_id'];
	if ($db_server == 'mysql' && !_invoice_check_fk(
		$_POST['biller_id'], $_POST['customer_id'],
		$invoice_type, $_POST['preference_id'])) {
		return null;
	}
	// Snapshot currency from preference; allow override from POST (JS pre-populated fields).
	// Always store decoded display form (€ not &#8364;) for consistent JS comparisons.
	$currency_sign = CurrencySignHelper::forDisplay($_POST['currency_sign'] ?? $new_pref_group['currency_sign'] ?? '');
	$currency_code = trim($_POST['currency_code'] ?? $new_pref_group['currency_code'] ?? '');

	// Resolve currency_id: user selection (POST) > lookup by sign+code > preference fallback
	require_once dirname(__DIR__) . '/class/siCurrencies.php';
	$currency_id = !empty($_POST['currency_id']) ? (int) $_POST['currency_id'] : null;
	if (!$currency_id && ($currency_code !== '' || $currency_sign !== '')) {
		$currRow = siCurrencies::findByCode($domain_id, $currency_code ?: '')
			?: siCurrencies::findBySign($domain_id, $currency_sign);
		if ($currRow) {
			$currency_id = (int) $currRow['id'];
		}
	}
	if (!$currency_id && !empty($new_pref_group['currency_id'])) {
		$currRow = siCurrencies::getById((int) $new_pref_group['currency_id'], $domain_id);
		if ($currRow) {
			$currency_id = (int) $currRow['id'];
		}
	}

	// Position is managed by si_currency (via currency_id) first, then preference fallback
	$currency_position = '';
	if ($currency_id > 0) {
		$currRow = siCurrencies::getById($currency_id, $domain_id);
		if ($currRow) {
			$currency_position = $currRow['currency_position'] ?? '';
		}
	}
	if ($currency_position !== 'left' && $currency_position !== 'right') {
		$currency_position = trim($new_pref_group['currency_position'] ?? '');
	}
	if ($currency_position !== 'left' && $currency_position !== 'right') {
		$currency_position = CurrencySignHelper::defaultPositionForSign($currency_sign, $currency_code);
	}

	if (!$currency_id && ($currency_sign !== '' || $currency_code !== '')) {
		$currRow = siCurrencies::findOrCreate($domain_id, $currency_sign, $currency_code, $currency_position);
		if ($currRow) {
			$currency_id = (int) $currRow['id'];
		}
	}

	// Denormalise currency_code and currency_locale from preference
	if ($currency_id > 0 && ($currency_code === '')) {
		$tmpCur = siCurrencies::getById($currency_id, $domain_id);
		if ($tmpCur) {
			$currency_code = $tmpCur['currency_code'] ?? '';
		}
	}
	$currency_locale = trim($new_pref_group['locale'] ?? '');

	$clean_date = SqlDateWithTime($_POST['date']);
	$ptId = isset($_POST['payment_term_id']) ? (int)$_POST['payment_term_id'] : 0;
	$termRow = ($ptId > 0) ? getPaymentTerm($ptId, $domain_id) : false;
	$paymentTermId = null;
	$dueDateSql = null;
	if ($termRow) {
		$paymentTermId = (int)$termRow['term_id'];
		$invYmd = substr($clean_date, 0, 10);
		$dueDateSql = PaymentTermCalculator::dueDateFromTerm($invYmd, $termRow);
	}

	$sql = "UPDATE
			".TB_PREFIX."invoices
		SET
			index_id = :index_id,
			biller_id = :biller_id,
			customer_id = :customer_id,
			preference_id = :preference_id,
			date = :date,
			note = :note,
			custom_field1 = :customField1,
			custom_field2 = :customField2,
			custom_field3 = :customField3,
			custom_field4 = :customField4,
			currency_sign = :currency_sign,
			denorm_currency_code = :currency_code,
			denorm_currency_locale = :currency_locale,
			currency_id = :currency_id,
			payment_term_id = :payment_term_id,
			due_date = :due_date
		WHERE
			id = :invoice_id
		AND domain_id = :domain_id";

	$ok = dbQuery($sql,
        ':index_id', $index_id,
		':biller_id', $_POST['biller_id'],
		':customer_id', $_POST['customer_id'],
		':preference_id', $_POST['preference_id'],
		':date', $clean_date,
		':note', trim($_POST['note']),
		':customField1', $_POST['customField1'],
		':customField2', $_POST['customField2'],
		':customField3', $_POST['customField3'],
		':customField4', $_POST['customField4'],
		':currency_sign', $currency_sign,
		':currency_code', $currency_code,
		':currency_locale', $currency_locale,
		':currency_id', $currency_id,
		':payment_term_id', $paymentTermId,
		':due_date', $dueDateSql,
		':invoice_id', $invoice_id,
		':domain_id', $domain_id
		);
	return $ok;
}

function insertInvoiceItem($invoice_id,$quantity,$product_id,$line_number,$line_item_tax_id,$description="", $unit_price="", $attribute="", $domain_id='') {

	global $logger;
	global $db_server;
	global $LANG;
    $domain_id = domain_id::get($domain_id);

	if (!is_array($line_item_tax_id)) {
		$line_item_tax_id = ($line_item_tax_id === '' || $line_item_tax_id === null) ? array() : array($line_item_tax_id);
	}
	if (!is_array($attribute)) {
		$attribute = array();
	}

    //do taxes

    $attr = array();
	$logger->log('Line item attributes: '.var_export($attribute,true), LegacyLogger::INFO);
    foreach($attribute as $k=>$v)
    {
        if($v !== '')
        {
            $attr[$k] = $v;
        }
        
    }

	$tax_total = getTaxesPerLineItem($line_item_tax_id,$quantity, $unit_price, $domain_id);

	$logger->log(' ', LegacyLogger::INFO);
	$logger->log(' ', LegacyLogger::INFO);
	$logger->log('Invoice: '.$invoice_id.' Tax '.$line_item_tax_id.' for line item '.$line_number.': '.$tax_total, LegacyLogger::INFO);
	$logger->log('Description: '.$description, LegacyLogger::INFO);
	$logger->log(' ', LegacyLogger::INFO);

	//line item gross total
	$gross_total = $unit_price  * $quantity;

	//line item total
	$total = $gross_total + $tax_total;	

	//Remove auto-fill description - refer include/js/si-conf.blade.php autofill section
	if ($description == $LANG['description'])
	{	
		$description ="";
	}

	if ($db_server == 'mysql') {
		$tax_ids = is_array($line_item_tax_id) ? $line_item_tax_id : array($line_item_tax_id);
		$checked_tax = false;
		foreach ($tax_ids as $tid) {
			if ($tid === '' || $tid === null) {
				continue;
			}
			$checked_tax = true;
			if (!_invoice_items_check_fk($invoice_id, $product_id, $tid, null)) {
				return null;
			}
		}
		if (!$checked_tax && !_invoice_items_check_fk($invoice_id, $product_id, null, null)) {
			return null;
		}
	}
	$sql = "INSERT INTO ".TB_PREFIX."invoice_items 
			(
				invoice_id, 
				domain_id, 
				quantity, 
				product_id, 
				unit_price, 
				tax_amount, 
				gross_total, 
				description, 
                total,
                attribute
			) 
			VALUES 
			(
				:invoice_id, 
				:domain_id,
				:quantity, 
				:product_id, 
				:unit_price, 
				:tax_amount, 
				:gross_total, 
				:description, 
                :total,
                :attribute
			)";


	dbQuery($sql,
		':invoice_id', $invoice_id,
		':domain_id', $domain_id,
		':quantity', $quantity,
		':product_id', $product_id,
		':unit_price', $unit_price,
	//	':tax_id', $tax['tax_id'],
	//	':tax_percentage', $tax['tax_percentage'],
		':tax_amount', $tax_total,
		':gross_total', $gross_total,
		':description', trim($description),
        ':total', $total,
        ':attribute',json_encode($attr)
		);

	invoice_item_tax(lastInsertId(),$line_item_tax_id,$unit_price,$quantity,"insert");
	//TODO fix this
	return true;
}

/*
Function: getTaxesPerLineItem
Purpose: get the total tax for the line item
*/
function getTaxesPerLineItem($line_item_tax_id, $quantity, $unit_price, $domain_id='')
{
	global $logger;
    $domain_id = domain_id::get($domain_id);

	$tax_total = 0;

	foreach($line_item_tax_id as $key => $value) 
	{
		$logger->log("Key: ".$key." Value: ".$value, LegacyLogger::INFO);
		$tax = getTaxRate($value, $domain_id);
		$logger->log('tax rate: '.$tax['tax_percentage'], LegacyLogger::INFO);

		$tax_amount = lineItemTaxCalc($tax, $unit_price, $quantity);
		//get Total tax for line item
		$tax_total = $tax_total + $tax_amount;

		//$logger->log('Qty: '.$quantity.' Unit price: '.$unit_price, LegacyLogger::INFO);
		//$logger->log('Tax rate: '.$tax['tax_percentage'].' Tax type: '.$tax['tax_type'].' Tax $: '.$tax_amount, LegacyLogger::INFO);

	}
	return $tax_total;
}

/*
Function: lineItemTaxCalc
Purpose: do the calc for the tax for tax x on line item y
*/
function lineItemTaxCalc($tax, $unit_price, $quantity)
{
	if($tax['type'] == "%")
	{
		$tax_amount = ( ($tax['tax_percentage'] / 100)  * $unit_price ) * $quantity;
	}
	if($tax['type'] == "$")
	{
		$tax_amount = $tax['tax_percentage'] * $quantity;
	}

	return $tax_amount;
}

/*
Function: invoice_item_tax
Purpose: insert/update the multiple taxes per line item into the si_invoice_item_tax table
*/
function invoice_item_tax($invoice_item_id, $line_item_tax_id, $unit_price, $quantity, $action='', $domain_id='') {
	
	global $logger;
    $domain_id = domain_id::get($domain_id);

	//if editing invoice delete all tax info then insert first then do insert again
	//probably can be done without delete - someone to look into this if required - TODO
	if ($action =="update")
	{

		$sql_delete = "DELETE from
							".TB_PREFIX."invoice_item_tax
					   WHERE
							invoice_item_id = :invoice_item_id";
		$logger->log("Invoice item: ".$invoice_item_id." tax lines deleted", LegacyLogger::INFO);

		dbQuery($sql_delete,':invoice_item_id',$invoice_item_id);

	}

	foreach($line_item_tax_id as $key => $value) 
	{
		if($value !== "")
		{
			$tax = getTaxRate($value, $domain_id);

			$logger->log("ITEM :: Key: ".$key." Value: ".$value, LegacyLogger::INFO);
			$logger->log('ITEM :: tax rate: '.$tax['tax_percentage'], LegacyLogger::INFO);
			$logger->log('ITEM :: domain_id: '.$domain_id, LegacyLogger::INFO);

			$tax_amount = lineItemTaxCalc($tax,$unit_price,$quantity);
			//get Total tax for line item (unused here)
			// $tax_total = $tax_total + $tax_amount;

			$logger->log('ITEM :: Qty: '.$quantity.' Unit price: '.$unit_price, LegacyLogger::INFO);
			$logger->log('ITEM :: Tax rate: '.$tax['tax_percentage'].' Tax type: '.$tax['type'].' Tax $: '.$tax_amount, LegacyLogger::INFO);

			$sql = "INSERT 
						INTO 
					".TB_PREFIX."invoice_item_tax 
					(
						invoice_item_id, 
						tax_id, 
						tax_type, 
						tax_rate, 
						tax_amount
					) 
					VALUES 
					(
						:invoice_item_id, 
						:tax_id,
						:tax_type,
						:tax_rate,
						:tax_amount
					)";

			dbQuery($sql,
				':invoice_item_id', $invoice_item_id,
				':tax_id', $tax['tax_id'],
				':tax_type', $tax['type'],
				':tax_rate', $tax['tax_percentage'],
				':tax_amount', $tax_amount
				);
		}
	}
	//TODO fix this
	return true;
}

function updateInvoiceItem($id, $quantity, $product_id, $line_number, $line_item_tax_id, $description, $unit_price, $attribute="", $domain_id='') {

	global $logger;
	global $LANG;
	global $db_server;
    $domain_id = domain_id::get($domain_id);

	if (!is_array($line_item_tax_id)) {
		$line_item_tax_id = ($line_item_tax_id === '' || $line_item_tax_id === null) ? array() : array($line_item_tax_id);
	}
	if (!is_array($attribute)) {
		$attribute = array();
	}

	//$product = getProduct($product_id);
	//$tax = getTaxRate($tax_id);

    $attr = array();
	$logger->log('Line item attributes: '.var_export($attribute,true), LegacyLogger::INFO);
    foreach($attribute as $k=>$v)
    {
        if($v !== '')
        {
            $attr[$k] = $v;
        }

    }

	$tax_total = getTaxesPerLineItem($line_item_tax_id,$quantity, $unit_price);

	$logger->log('Line item id: '.$id.' Tax '.$line_item_tax_id.' for line item '.$line_number.': '.$tax_total, LegacyLogger::INFO);
	$logger->log('Description: '.$description, LegacyLogger::INFO);
	$logger->log(' ', LegacyLogger::INFO);

	//line item gross total
	$gross_total = $unit_price  * $quantity;

	//line item total
	$total = $gross_total + $tax_total;	

	//Remove auto-fill description - refer include/js/si-conf.blade.php autofill section
	if ($description == $LANG['description'])
	{	
		$description ="";
	}

	if ($db_server == 'mysql') {
		$tax_ids = is_array($line_item_tax_id) ? $line_item_tax_id : array($line_item_tax_id);
		$checked_tax = false;
		foreach ($tax_ids as $tid) {
			if ($tid === '' || $tid === null) {
				continue;
			}
			$checked_tax = true;
			if (!_invoice_items_check_fk(null, $product_id, $tid, 'update')) {
				return null;
			}
		}
		if (!$checked_tax && !_invoice_items_check_fk(null, $product_id, null, 'update')) {
			return null;
		}
	}

	$sql = "UPDATE ".TB_PREFIX."invoice_items 
	SET quantity =  :quantity,
	product_id = :product_id,
	unit_price = :unit_price,
	tax_amount = :tax_amount,
	gross_total = :gross_total,
	description = :description,
	total = :total,			
	attribute = :attribute			
	WHERE id = :id AND domain_id = :domain_id";

	dbQuery($sql,
		':quantity', $quantity,
		':product_id', $product_id,
		':unit_price', $unit_price,
		':tax_amount', $tax_total,
		':gross_total', $gross_total,
		':description', $description,
		':total', $total,
        ':attribute',json_encode($attr),
		':id', $id,
		':domain_id', $domain_id
		);

	//if from a new invoice item in the edit page user lastInsertId()
	($id == null) ? $id = lastInsertId() : $id  =$id ;
	invoice_item_tax($id,$line_item_tax_id,$unit_price,$quantity,"update");

	return true;
}

function maxInvoice($domain_id='') {

	global $LANG;
    $domain_id = domain_id::get($domain_id);

	$sql = "SELECT max(id) as maxId FROM ".TB_PREFIX."invoices WHERE domain_id = :domain_id";

	$sth = dbQuery($sql, ':domain_id', $domain_id);
	return $sth->fetch();

//while ($Array_max = mysql_fetch_array($result_max) ) {
//$max_invoice_id = $Array_max['max_inv_id'];
}

function calc_invoice_paid($inv_idField, $domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	#amount paid calc - start
	$x1 = "SELECT COALESCE(SUM(ac_amount), 0) AS amount FROM ".TB_PREFIX."payment WHERE ac_inv_id = :inv_id AND domain_id = :domain_id";
	$sth = dbQuery($x1, ':inv_id', $inv_idField, ':domain_id',$domain_id);
	while ($result_x1Array = $sth->fetch()) {
		$invoice_paid_Field = $result_x1Array['amount'];
		$invoice_paid_Field_format = number_format($result_x1Array['amount'],2);
		#amount paid calc - end
		return $invoice_paid_Field;
	}
}

function calc_customer_total($customer_id, $domain_id='', $isReal=false) {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$real1 = '';
	$real2 = '';
	if ($isReal) {
		$real1 = " LEFT JOIN ".TB_PREFIX."preferences pr ON (pr.pref_id = iv.preference_id AND pr.domain_id = iv.domain_id)";
		$real2 = " AND pr.status = 1";
	}

    $sql ="SELECT
		COALESCE(SUM(ii.total),  0) AS total 
	FROM
		".TB_PREFIX."invoice_items ii INNER JOIN
		".TB_PREFIX."invoices iv ON (iv.id = ii.invoice_id AND iv.domain_id = ii.domain_id)
		$real1
	WHERE  
		iv.customer_id  = :customer
	AND ii.domain_id = :domain_id
	$real2";

    $sth = dbQuery($sql, ':customer', $customer_id, ':domain_id',$domain_id);
	$invoice = $sth->fetch();

	//return number_format($invoice['total'],"#########.##");
	return $invoice['total'];
}

function calc_customer_paid($customer_id, $domain_id='', $isReal=false) {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$real1 = '';
	$real2 = '';
	if ($isReal) {
		$real1 = " LEFT JOIN ".TB_PREFIX."preferences pr ON (pr.pref_id = iv.preference_id AND pr.domain_id = iv.domain_id)";
		$real2 = " AND pr.status = 1";
	}

#amount paid calc - start
	$sql = "
	SELECT COALESCE(SUM(ap.ac_amount), 0) AS amount 
	FROM
		".TB_PREFIX."payment ap INNER JOIN
		".TB_PREFIX."invoices iv ON (iv.id = ap.ac_inv_id AND iv.domain_id = ap.domain_id)
		$real1
	WHERE 
		iv.customer_id = :customer
	AND ap.domain_id = :domain_id
	$real2";

	$sth = dbQuery($sql, ':customer', $customer_id, ':domain_id',$domain_id);
	$invoice = $sth->fetch();

	return $invoice['amount'];
}

/**
* Function: calc_invoice_tax
* 
* Calculates the total tax for a given invoices
*
* Arguments:
* invoice_id		- The name of the field, ie. Custom Field 1, etc..
**/
function calc_invoice_tax($invoice_id, $domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	#invoice total tax
	$sql ="SELECT SUM(tax_amount) AS total_tax FROM ".TB_PREFIX."invoice_items WHERE invoice_id = :invoice_id AND domain_id = :domain_id";
	$sth = dbQuery($sql, ':invoice_id', $invoice_id, ':domain_id',$domain_id);

	$tax = $sth->fetch();
	if ($tax === false) {
		return null;
	}

	return $tax['total_tax'];
}
