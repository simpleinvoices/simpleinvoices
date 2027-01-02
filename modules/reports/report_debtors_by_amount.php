<?php
$__rpt_name = basename(__FILE__, '.php');
$__rpt_params = ['page' => si_report_page_requested()];
if (($__rpt = report_cache_get($__rpt_name, (int)$auth_session->domain_id, $__rpt_params)) !== null) { foreach ($__rpt as $k => $v) $bladeView->assign($k, $v); return; }
$__rpt_snap = array_keys($bladeView->getAssigns());

  $from = ' FROM ' . TB_PREFIX . 'invoices iv
	WHERE iv.domain_id = :domain_id AND iv.denorm_preference_status = 1 AND iv.denorm_amount_owing > 0';
  $sql = 'SELECT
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
      iv.denorm_currency_code' . $from . ' ORDER BY iv.denorm_amount_owing DESC, iv.id DESC';

  $summary = dbQuery('SELECT COUNT(*) AS cnt, SUM(iv.denorm_amount_owing) AS owed' . $from, ':domain_id', $auth_session->domain_id)->fetch();
  $total_owed = (float) $summary['owed'];
  $report_page = si_report_page((int) $summary['cnt']);
  $invoices = dbQuery($sql . $report_page['sql'], ':domain_id', $auth_session->domain_id)->fetchAll(PDO::FETCH_ASSOC);

  $inv = si_report_active_invoice_count($auth_session->domain_id);
  $chart_rows = dbQuery($sql . ' LIMIT ' . si_report_chart_display_limit(), ':domain_id', $auth_session->domain_id)->fetchAll(PDO::FETCH_ASSOC);
  $chart_pack = [
    'rows'  => $chart_rows,
    'guard' => si_report_chart_display_guard(si_report_chart_allow($inv, $report_page['total']), $report_page['total'], count($chart_rows)),
  ];

  $bladeView -> assign('report_page', $report_page);
  $bladeView -> assign('data', $invoices);
  $bladeView -> assign('report_chart_data', $chart_pack['rows']);
  $bladeView -> assign('total_owed', $total_owed);
  $bladeView -> assign('report_chart_guard', $chart_pack['guard']);

  $bladeView -> assign('pageActive', 'report');
  $bladeView -> assign('active_tab', '#home');
report_cache_set($__rpt_name, (int)$auth_session->domain_id,
    array_diff_key($bladeView->getAssigns(), array_flip($__rpt_snap)), $__rpt_params);
?>
