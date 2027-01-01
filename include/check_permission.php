<?php

global $auth_session;

	// Install wizard: no ACL until schema and essential data exist (guest OK).
	if ($module === 'install' && (!$install_tables_exists || !$install_data_exists)) {
		return;
	}

	$acl_action = $_GET['action'] ?? null;
	$role_name  = $auth_session->role_name ?? '';

	if ($module === null || $module === '') {
		// The home page shows totals for the whole organisation.
		if (in_array($role_name, ['customer', 'biller', 'viewer'], true)) {
			header('Location: index.php?module=invoices&view=manage');
			exit;
		}
		$checkPermission = "allowed";
	} else {
		// The page and the action must both be allowed: the action comes from the
		// URL too, so on its own it says nothing about which page will run.
		$checkPermission = $acl->isAllowed($role_name, $module, $view)
			&& ($acl_action === null || (is_string($acl_action) && $acl->isAllowed($role_name, $module, $acl_action)))
			? "allowed" : "denied";
	}

//customers can only open their own record
if ($role_name === 'customer' && $module === 'customers' && (int) ($_GET['id'] ?? 0) !== (int) $auth_session->user_id)
{
	$checkPermission = "denied";
}

//echo $module." :: ".$_GET['action'];
$checkPermission == "denied" ? exit($LANG['denied_page']) :"" ;
