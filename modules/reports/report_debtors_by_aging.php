<?php
$__rpt_name = basename(__FILE__, '.php');
$__rpt_params = ['page' => si_report_page_requested()];
if (($__rpt = report_cache_get($__rpt_name, (int)$auth_session->domain_id, $__rpt_params)) !== null) { foreach ($__rpt as $k => $v) $bladeView->assign($k, $v); return; }
$__rpt_snap = array_keys($bladeView->getAssigns());

/*
 * Debtors by aging - age in days and bucket from SQL.
 * One row per invoice: denormalised totals on si_invoices.
 */

global $db_server;

$age_days_sql = '';
switch ($db_server) {
    case 'pgsql':
        $age_days_sql = '(CURRENT_DATE - iv.date::date)';
        break;
    case 'sqlite':
        $age_days_sql = "CAST((julianday('now') - julianday(date(iv.date))) AS INTEGER)";
        break;
    default:
        $age_days_sql = 'DATEDIFF(CURDATE(), DATE(iv.date))';
        break;
}

$from = ' FROM ' . TB_PREFIX . 'invoices iv
		WHERE iv.domain_id = :domain_id AND iv.denorm_preference_status = 1 AND iv.denorm_amount_owing > 0';

$total_owed = 0;
$periods    = [
    '0-14'  => ['name' => '0-14', 'invoices' => [], 'count' => 0, 'sum_total' => 0],
    '15-30' => ['name' => '15-30', 'invoices' => [], 'count' => 0, 'sum_total' => 0],
    '31-60' => ['name' => '31-60', 'invoices' => [], 'count' => 0, 'sum_total' => 0],
    '61-90' => ['name' => '61-90', 'invoices' => [], 'count' => 0, 'sum_total' => 0],
    '90+'   => ['name' => '90+', 'invoices' => [], 'count' => 0, 'sum_total' => 0],
];

$bucket_sql = "CASE WHEN $age_days_sql <= 14 THEN '0-14'
		WHEN $age_days_sql <= 30 THEN '15-30'
		WHEN $age_days_sql <= 60 THEN '31-60'
		WHEN $age_days_sql <= 90 THEN '61-90'
		ELSE '90+' END";

// Totals cover every invoice. The list shows one page of them, oldest first.
$count = 0;
foreach (dbQuery("SELECT bucket, COUNT(*) AS cnt, SUM(owing) AS owed
		FROM (SELECT $bucket_sql AS bucket, iv.denorm_amount_owing AS owing $from) x
		GROUP BY bucket", ':domain_id', $auth_session->domain_id)->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $periods[$row['bucket']]['count'] = (int) $row['cnt'];
    $periods[$row['bucket']]['sum_total'] = (float) $row['owed'];
    $total_owed += (float) $row['owed'];
    $count += (int) $row['cnt'];
}

$report_page = si_report_page($count);
$invoices = dbQuery("SELECT
			iv.id,
			iv.index_id,
			iv.denorm_index_name AS index_name,
			iv.denorm_biller_name AS biller,
			iv.denorm_customer_name AS customer,
			iv.denorm_invoice_total AS inv_total,
			iv.denorm_amount_paid AS inv_paid,
			iv.denorm_amount_owing AS inv_owing,
			iv.date,
			iv.currency_sign,
			iv.denorm_currency_code,
			$age_days_sql AS age,
			$bucket_sql AS bucket
		$from
		ORDER BY iv.date ASC, iv.id ASC" . $report_page['sql'], ':domain_id', $auth_session->domain_id)->fetchAll(PDO::FETCH_ASSOC);
foreach ($invoices as $invoice) {
    $periods[$invoice['bucket']]['invoices'][] = $invoice;
}

$bladeView->assign('report_page', $report_page);
$bladeView->assign('data', $periods);
$bladeView->assign('total_owed', $total_owed);

$bladeView->assign('pageActive', 'report');
$bladeView->assign('active_tab', '#home');
report_cache_set($__rpt_name, (int)$auth_session->domain_id,
    array_diff_key($bladeView->getAssigns(), array_flip($__rpt_snap)), $__rpt_params);
