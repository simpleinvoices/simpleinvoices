<?php

	checkLogin();

$bladeView -> assign('pageActive', 'report');
$bladeView -> assign('active_tab', '#home');
	
	$bladeView->display("templates/default/menu.blade.php");
	$bladeView->display("templates/default/main.blade.php");
	
	$startdate	= (isset($_POST['startdate'])) ? $_POST['startdate'] : date("Y-m-d",strtotime("last Year"));
	$startdate = htmlsafe($startdate);
	$enddate	= (isset($_POST['enddate']))   ? $_POST['enddate']   : date("Y-m-d",strtotime("now"));
	$enddate = htmlsafe($enddate);
	
	$sql = "SELECT l.*, u.email
	FROM
	".TB_PREFIX."log l INNER JOIN 
	".TB_PREFIX."user u ON (u.id = l.userid AND u.domain_id = l.domain_id)
	WHERE l.domain_id = :domain_id 
	  AND l.timestamp BETWEEN :start AND :end 
	ORDER BY l.timestamp";
	
	$sth = dbQuery($sql, ':start', $startdate, ':end', $enddate.' 23:59:59', ':domain_id', $auth_session->domain_id);
	$sqls = null;
	$sqls = $sth->fetchAll();
	
	echo <<<EOD
		<div style="text-align:left;">
		<br /><br />
		<form action="index.php?module=reports&amp;view=database_log" method="post">
		<input type="text" class="date-picker" name="startdate" id="date1" value='$startdate' /><br /><br />
		<input type="text" class="date-picker" name="enddate" id="date2" value='$enddate' /><br /><br />
		<input type="submit" value="Show">
		</form>
EOD;

	echo "<br /><b>Invoice created</b><br />";
	foreach($sqls as $sql) {
		$pattern = "/.*INSERT\s+INTO\s+".TB_PREFIX."invoices\s+/im";
		
		if(preg_match($pattern,$sql['sqlquerie'])) {
			$user = htmlsafe($sql['email']).' (id '.htmlsafe($sql['userid']).')';
			echo "User $user created invoice ".(int) $sql['last_id']." on ".htmlsafe($sql['timestamp']).".<br />";
		}
	}

	echo "<br /><b>Invoice modified</b><br />";		
	foreach($sqls as $sql) {
		$pattern = "/.*UPDATE\s+".TB_PREFIX."invoices\s+SET/im";
		if(preg_match($pattern,$sql['sqlquerie'],$match)) {
			$user = htmlsafe($sql['email']).' (id '.htmlsafe($sql['userid']).')';
			echo "User $user modified an invoice on ".htmlsafe($sql['timestamp']).".<br />";
		}
	}
	
	echo "<br /><b>Payment Process</b><br />";

	foreach($sqls as $sql) {
	
		$pattern = "/.*INSERT\s+INTO\s+".TB_PREFIX."payment\s+/im";
		
		if(preg_match($pattern,$sql['sqlquerie'],$match)) {
			$user = htmlsafe($sql['email']).' (id '.htmlsafe($sql['userid']).')';
			echo "User $user added payment ".(int) $sql['last_id']." on ".htmlsafe($sql['timestamp']).".<br />";
		}
	}
	
	echo "</div>";
exit();	
?>
