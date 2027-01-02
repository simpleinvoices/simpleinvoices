<?php

/*
* Script: process_ajax.php
* 	Do the autocomplete of invoice id in the process payment page
*
* License:
*	 GPL v2 or above
*/

checkLogin();

$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if ($q === '') return;

$invoice = new invoice();
$invoice->query = $q;
$invoice->qtype = 'iv.index_id';

foreach ($invoice->select_all('', 'DESC', 50)->fetchAll() as $row) {
	$row = array_map('htmlsafe', array_merge($row, [
		'total' => number_format($row['invoice_total'], 2),
		'paid'  => number_format($row['INV_PAID'], 2),
		'owing' => number_format($row['owing'], 2),
	]));
	echo "{$row['id']}|<table><tr><td class='details_screen'></td><td>{$row['index_name']}</td><td  class='details_screen'>Total: </td><td>{$row['total']} </td></tr><tr><td class='details_screen'>Biller: </td><td>{$row['biller']} </td><td class='details_screen'>Paid: </td><td>{$row['paid']} </td></tr><tr><td class='details_screen'>Customer: </td><td>{$row['customer']} </td><td class='details_screen'>Owing: </td><td><u>{$row['owing']}</u></td></tr></table>\n";
}
exit;
