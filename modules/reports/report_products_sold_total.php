<?php
$__rpt_name = basename(__FILE__, '.php');
if (($__rpt = report_cache_get($__rpt_name, (int)$auth_session->domain_id)) !== null) { foreach ($__rpt as $k => $v) $bladeView->assign($k, $v); return; }
$__rpt_snap = array_keys($bladeView->getAssigns());

  $inv_count = si_report_active_invoice_count($auth_session->domain_id);

  // Group by product id so distinct products are not merged when descriptions match
  $sql = "
SELECT
	  p.id AS product_id
	, p.description
	, x.sum_quantity
FROM (
	SELECT ii.product_id, SUM(ii.quantity) AS sum_quantity
	FROM ".TB_PREFIX."invoice_items ii
		INNER JOIN ".TB_PREFIX."invoices iv ON (iv.id = ii.invoice_id AND iv.domain_id = ii.domain_id)
	WHERE ii.domain_id = :domain_id AND iv.denorm_preference_status = 1
	GROUP BY ii.product_id
) x
	INNER JOIN ".TB_PREFIX."products p ON (p.id = x.product_id AND p.domain_id = :domain_id2)
WHERE p.visible != 0
ORDER BY p.description, p.id
";

  $product_sales = dbQuery($sql, ':domain_id', $auth_session->domain_id, ':domain_id2', $auth_session->domain_id);

  $total_quantity = 0;
  $products = array();

  while ($product = $product_sales->fetch()) {
      $total_quantity += $product['sum_quantity'];
      array_push($products, $product);
  }

  $chart_pack = si_report_chart_top_rows_by_key($products, 'sum_quantity', $inv_count, 1);

  $bladeView->assign('data', $products);
  $bladeView->assign('report_chart_data', $chart_pack['rows']);
  $bladeView->assign('total_quantity', $total_quantity);
  $bladeView->assign('report_chart_guard', $chart_pack['guard']);

  $bladeView->assign('pageActive', 'report');
  $bladeView->assign('active_tab', '#home');
report_cache_set($__rpt_name, (int)$auth_session->domain_id,
    array_diff_key($bladeView->getAssigns(), array_flip($__rpt_snap)));
?>