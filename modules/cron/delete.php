<?php

checkLogin();

	$sql = "DELETE FROM ".TB_PREFIX."cron WHERE id = :id AND domain_id = :domain_id";
	$sth = dbQuery($sql, ':id', (int)$_GET['id'], ':domain_id',domain_id::get()) 
		or die(htmlsafe(end($dbh->errorInfo())));
	$saved = !empty($sth) ? "true" : "false";

$bladeView -> assign('saved',$saved);

$bladeView -> assign('pageActive', 'cron');
$bladeView -> assign('subPageActive', 'cron_manage');
$bladeView -> assign('active_tab', '#money');
