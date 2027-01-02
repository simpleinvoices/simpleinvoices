<?php
/**
 * AJAX endpoint: search invoices by number, biller or customer, newest first.
 * URL: index.php?module=payments&view=invoice_search_ajax&q=<term>[&owing=1]
 * Returns a JSON array of {id, text, owing, currency_sign}
 */

checkLogin();

$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$where = 'iv.domain_id = :domain_id';
$binds = [':domain_id', $auth_session->domain_id];

if (!empty($_GET['owing'])) {
	$where .= ' AND iv.denorm_preference_status = 1 AND iv.denorm_amount_owing > 0';
}
if ($q !== '') {
	$where .= ' AND (' . si_sql_search('iv.denorm_index_name', ':q1') . ' OR ' . si_sql_search('iv.denorm_biller_name', ':q2')
		. ' OR ' . si_sql_search('iv.denorm_customer_name', ':q3') . ')';
	array_push($binds, ':q1', "%$q%", ':q2', "%$q%", ':q3', "%$q%");
}

$rows = dbQuery('SELECT iv.id, iv.denorm_index_name, iv.denorm_biller_name, iv.denorm_customer_name,
		iv.denorm_invoice_total, iv.denorm_amount_owing, iv.currency_sign
	FROM ' . TB_PREFIX . "invoices iv WHERE $where ORDER BY iv.id DESC LIMIT 50", ...$binds)->fetchAll(PDO::FETCH_ASSOC);

$output = [];
foreach ($rows as $row) {
	$text = "{$row['denorm_index_name']} ({$row['denorm_biller_name']}, {$row['denorm_customer_name']}, {$LANG['total']} " . siLocal::number($row['denorm_invoice_total']);
	if (!empty($_GET['owing'])) {
		$text .= " : {$LANG['owing']} " . siLocal::number($row['denorm_amount_owing']);
	}
	$output[] = [
		'id' => (int) $row['id'],
		'text' => $text . ')',
		'owing' => siLocal::number_formatted($row['denorm_amount_owing']),
		'currency_sign' => CurrencySignHelper::forDisplay($row['currency_sign'] ?? ''),
	];
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode($output);
exit;
