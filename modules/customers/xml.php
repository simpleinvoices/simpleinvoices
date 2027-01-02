<?php

header("Content-type: text/xml");

//global $auth_session;
//global $dbh;

$start = (isset($_REQUEST['start'])) ? $_REQUEST['start'] : "0" ;
$dir = (isset($_REQUEST['sortorder'])) ? $_REQUEST['sortorder'] : "ASC" ;
$sort = (isset($_REQUEST['sortname'])) ? $_REQUEST['sortname'] : "name" ;
$rp = (isset($_REQUEST['rp'])) ? $_REQUEST['rp'] : "25" ;
$page = (isset($_REQUEST['page'])) ? $_REQUEST['page'] : "1" ;

$rp = is_scalar($rp ?? ($limit ?? null)) ? max(1, min(500, (int) ($rp ?? $limit))) : 25;
$page = is_scalar($page) ? max(1, min(1000000, (int) $page)) : 1;

$xml ="";

function sql($type='', $start, $dir, $sort, $rp, $page )
{
	global $config;
	global $LANG;
	global $auth_session;

	$valid_search_fields = array('c.id', 'c.name');

	//SC: Safety checking values that will be directly subbed in
	if (intval($page) != $page) {
		$start = 0;
	}

	if (intval($rp) != $rp) {
		$rp = 25;
	}

	/*SQL Limit - start*/
	$start = (($page-1) * $rp);
	$limit = "LIMIT $rp OFFSET $start";

	if($type =="count")
	{
		unset($limit);
		$limit;
	}
	/*SQL Limit - end*/

	if (!preg_match('/^(asc|desc)$/iD', $dir)) {
		$dir = 'DESC';
	}

	$where = "";
	$query = $_REQUEST['query'] ?? null;
	$qtype = $_REQUEST['qtype'] ?? null;
	if ( ! (empty($qtype) || empty($query)) ) {
		if ( in_array($qtype, $valid_search_fields) ) {
			$where = " AND " . si_sql_search($qtype) . " ";
		} else {
			$qtype = null;
			$query = null;
		}
	}

	if ($type == "count") {
		$binds = empty($query) ? [] : [':query', "%$query%"];
		return dbQuery("SELECT COUNT(*) FROM ".TB_PREFIX."customers c WHERE c.domain_id = :domain_id $where",
			':domain_id', $auth_session->domain_id, ...$binds);
	}

	/*Check that the sort field is OK*/
	$validFields = array('CID', 'name', 'department', 'customer_total', 'paid', 'owing', 'enabled');

	if (in_array($sort, $validFields)) {
		$sort = $sort;
	} else {
		$sort = "CID";
	}

	$sort = $sort === 'CID' ? 'id' : $sort;
	// Sorting by a customer column needs the totals of only the customers on this page.
	$sort_by_total = in_array($sort, ['customer_total', 'paid', 'owing'], true);
	$page_first = $sort_by_total ? '' : "ORDER BY c.$sort $dir, c.id $dir $limit";
	$page_last = $sort_by_total ? $limit : '';

	// Drafts are left out of every total, as they are on the customer's own page.
	$sql = "SELECT c.id, c.name, c.department, c.enabled
				, COALESCE(SUM(iv.denorm_invoice_total), 0) AS customer_total
				, COALESCE(SUM(iv.denorm_amount_paid), 0) AS paid
				, COALESCE(SUM(iv.denorm_amount_owing), 0) AS owing
			FROM
				(SELECT c.id, c.domain_id, c.name, c.department, c.enabled
					FROM ".TB_PREFIX."customers c
					WHERE c.domain_id = :domain_id $where
					$page_first) c
				LEFT JOIN ".TB_PREFIX."invoices iv
					ON (iv.customer_id = c.id AND iv.domain_id = c.domain_id AND iv.denorm_preference_status = 1)
			GROUP BY c.id, c.name, c.department, c.enabled
			ORDER BY ".($sort_by_total ? $sort : "c.$sort")." $dir, c.id $dir
			$page_last";

	if (empty($query)) {
		$result = dbQuery($sql, ':domain_id', $auth_session->domain_id);
	} else {
		$result = dbQuery($sql, ':domain_id', $auth_session->domain_id, ':query', "%$query%");
	}

	return $result;

}	

$sth = sql('', $start, $dir, $sort, $rp, $page);
$sth_count_rows = sql('count', $start, $dir, $sort, $rp, $page);

$customers = $sth->fetchAll(PDO::FETCH_ASSOC);

$count = (int) $sth_count_rows->fetchColumn();

	$xml .= "<rows>";
	$xml .= "<page>$page</page>";
	$xml .= "<total>$count</total>";

	foreach ($customers as $row) {
		$row['enabled'] = $row['enabled'] == 0 ? $LANG['disabled'] : $LANG['enabled'];
		$name_esc = htmlspecialchars($row['name']);
		$action  = '<div class="dropdown">';
		$action .= '<a class="btn btn-outline-secondary dropdown-toggle btn-sm-mobile" data-bs-toggle="dropdown" aria-expanded="false"><span class="d-none d-sm-inline-flex align-items-center"><i class="ti ti-settings me-1"></i>'.$LANG['actions'].'</span><span class="d-sm-none"><i class="ti ti-dots-vertical" aria-hidden="true"></i></span></a>';
		$action .= '<div class="dropdown-menu dropdown-menu-end">';
		$action .= '<a class="dropdown-item" href="index.php?module=customers&amp;view=details&amp;id='.$row['id'].'&amp;action=view"><i class="ti ti-eye me-2"></i>'.$LANG['view'].' '.$name_esc.'</a>';
		$action .= '<a class="dropdown-item" href="index.php?module=customers&amp;view=details&amp;id='.$row['id'].'&amp;action=edit"><i class="ti ti-edit me-2"></i>'.$LANG['edit'].' '.$name_esc.'</a>';
		$action .= '</div></div>';
		$xml .= "<row id='".$row['id']."'>";
		$xml .= "<cell><![CDATA[".$action."]]></cell>";
		$xml .= "<cell>" . siGridXmlCell($row['name']) . "</cell>";
		$xml .= "<cell><![CDATA[".siLocal::number($row['customer_total'])."]]></cell>";
		$xml .= "<cell><![CDATA[".siLocal::number($row['paid'])."]]></cell>";
		$xml .= "<cell><![CDATA[".siLocal::number($row['owing'])."]]></cell>";
		if ($row['enabled']==$LANG['enabled']) {
			$xml .= "<cell><![CDATA[<img src='images/common/tick.png' alt='".$row['enabled']."' title='".$row['enabled']."' />]]></cell>";				
		}	
		else {
			$xml .= "<cell><![CDATA[<img src='images/common/cross.png' alt='".$row['enabled']."' title='".$row['enabled']."' />]]></cell>";				
		}
		$xml .= "</row>";		
	}
	$xml .= "</rows>";

echo $xml;
?>
