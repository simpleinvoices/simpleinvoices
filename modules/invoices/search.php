<?php
/*
* Script: search.php
* 	search invoice page
*
* Authors:
*	 Justin Kelly, Nicolas Ruflin
*
* Last edited:
* 	 2008-03-09 - John Gates
*
* License:
*	 GPL v2 or above
*
* Website:
* 	https://simpleinvoices.org
 */
//stop the direct browsing to this file - let index.php handle which files get displayed
checkLogin();

$bladeView->display("templates/default/menu.blade.php");
$bladeView->display("templates/default/main.blade.php");

	$startdate = (isset($_POST['startdate'])) ? $_POST['startdate'] : date("Y-m-d",strtotime("last Year"));
	$startdate = htmlsafe($startdate);
	$enddate   = (isset($_POST['enddate']))   ? $_POST['enddate']   : date("Y-m-d",strtotime("now"));
	$enddate = htmlsafe($enddate);



echo <<<EOD
<div style="text-align:left;">
<b>{$LANG['search_invoices']}</b><br />
<br />
<b>{$LANG['search_by_names']}</b><br />
<form action="index.php?module=invoices&view=search" method="post">
<table width="18%"  border="0">
  <tr>
    <td width="6%"><div align="right">{$LANG['biller']}: </div></td>
    <td width="94%"><input type="text" name="biller"></td>
  </tr>
  <tr>
    <td><div align="right">{$LANG['customer']}:</div></td>
    <td><input type="text" name="customer"></td>
  </tr>
  <tr>
    <td><div align="right">
      <input type="submit" value="{$LANG['grid_search']}">
    </div></td>
    <td>&nbsp;</td>
  </tr>
</table>

</form>
<br />
<br />


<b>{$LANG['search_by_date']}</b>
<form action="index.php?module=invoices&view=search" method="post">
<input type="date" name="startdate" id="date1" value='$startdate' /><br /><br />
<input type="date" name="enddate" id="date2" value='$enddate' /><br /><br />
<input type="submit" value="{$LANG['grid_search']}">
</form>
<br />

EOD;

$where = '';
$binds = [];
if (isset($_POST['startdate'], $_POST['enddate'])) {
	$where = ' AND iv.date >= :start AND iv.date < :end';
	$day = fn ($value) => date('Y-m-d', strtotime((string) $value) ?: 0);
	$binds = [':start', $day($startdate), ':end', date('Y-m-d', strtotime($day($enddate) . ' +1 day'))];
} elseif (isset($_POST['biller']) || isset($_POST['customer'])) {
	$where = ' AND ' . si_sql_search('iv.denorm_biller_name', ':biller') . ' AND ' . si_sql_search('iv.denorm_customer_name', ':customer');
	$binds = [':biller', '%' . ($_POST['biller'] ?? '') . '%', ':customer', '%' . ($_POST['customer'] ?? '') . '%'];
}

if ($where !== '') {
	// Biller and customer logins only see their own invoices.
	if (in_array($auth_session->role_name ?? '', ['biller', 'customer'], true)) {
		$where .= " AND iv.{$auth_session->role_name}_id = " . (int) $auth_session->user_id;
	}
	$sth = dbQuery("SELECT iv.id, iv.denorm_index_name, iv.date, iv.denorm_biller_name, iv.denorm_customer_name, ty.inv_ty_description
		FROM ".TB_PREFIX."invoices iv LEFT JOIN ".TB_PREFIX."invoice_type ty ON (ty.inv_ty_id = iv.type_id)
		WHERE iv.domain_id = :domain_id $where ORDER BY iv.id DESC LIMIT 500", ':domain_id', $auth_session->domain_id, ...$binds);
	echo "<b>{$LANG['results']}</b>";
	echo "<table border=1 cellpadding=2 cellspacing=2>";
	echo "<tr><td>&nbsp;{$LANG['invoice_number']}&nbsp;</td><td>&nbsp;{$LANG['date']}</td><td>&nbsp;{$LANG['biller']}</td><td>&nbsp;{$LANG['customer']}</td><td>&nbsp;{$LANG['type']}</td></tr>";
	while ($res = $sth->fetch(PDO::FETCH_ASSOC)) {
		$res = array_map('htmlsafe', $res);
		echo "<tr>";
		echo "<td>&nbsp;<a href='index.php?module=invoices&amp;view=quick_view&amp;id={$res['id']}'>{$res['denorm_index_name']}</a></td>
		<td>&nbsp; {$res['date']} &nbsp;</td>
		<td>&nbsp; {$res['denorm_biller_name']} &nbsp;</td>
		<td>&nbsp; {$res['denorm_customer_name']} &nbsp;</td>
		<td>&nbsp; {$res['inv_ty_description']} &nbsp;</td>";
		echo "</tr>";
	}
	echo "</table>";
}

echo "</div>";

$pageActive = "invoices";
//getMenuStructure();
// till template is made
exit();

/*
"Enhancements to Invoice Manage page
Initially the invoice manage will display blank screen with only options to search. The search criteria could be on the following:
1. from and To Date
2. Customer wise
3. Biller wise
4. Type
5. Owing greater than zero
6. All"*/

?>
