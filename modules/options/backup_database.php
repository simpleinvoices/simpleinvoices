<?php

//stop the direct browsing to this file - let index.php handle which files get displayed

checkLogin();

$bladeView -> assign('pageActive', 'backup');
$bladeView -> assign('active_tab', '#setting');
$backup_action = 'backup_database';
$errors        = [];
$import_success = false;

$op = ($_POST['op'] ?? '');

// ── SQL backup download ────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $op === 'backup_db') {
	requireCSRFProtection($backup_action);

	$today    = date("Ymd_His");
	$filename = "simple_invoices_backup_{$today}.sql";

	header('Content-Type: application/octet-stream');
	header('Content-Disposition: attachment; filename="' . $filename . '"');
	header('Cache-Control: no-cache, no-store, must-revalidate');
	header('Pragma: no-cache');
	header('Expires: 0');

	$oBack  = new backup_db();
	$handle = fopen('php://output', 'wb');
	$oBack->start_backup($handle);
	fclose($handle);
	exit();
}

// ── JSON export download ───────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $op === 'export_json') {
	requireCSRFProtection($backup_action);

	$today    = date("Ymd_His");
	$filename = "simple_invoices_data_{$today}.json";

	header('Content-Type: application/octet-stream');
	header('Content-Disposition: attachment; filename="' . $filename . '"');
	header('Cache-Control: no-cache, no-store, must-revalidate');
	header('Pragma: no-cache');
	header('Expires: 0');

	$oBack  = new backup_db();
	$handle = fopen('php://output', 'wb');
	$oBack->export_json($handle);
	fclose($handle);
	exit();
}

// ── JSON import ────────────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $op === 'import_json') {
	requireCSRFProtection($backup_action);

	$upload = $_FILES['json_file'] ?? null;

	if (!$upload || $upload['error'] !== UPLOAD_ERR_OK) {
		$upload_errors = [
			UPLOAD_ERR_INI_SIZE   => $LANG['upload_too_large'] ?? '',
			UPLOAD_ERR_FORM_SIZE  => $LANG['upload_too_large'] ?? '',
			UPLOAD_ERR_PARTIAL    => $LANG['upload_partial'] ?? '',
			UPLOAD_ERR_NO_FILE    => $LANG['upload_no_file'] ?? '',
			UPLOAD_ERR_NO_TMP_DIR => $LANG['upload_no_tmp_dir'] ?? '',
			UPLOAD_ERR_CANT_WRITE => $LANG['upload_cant_write'] ?? '',
			UPLOAD_ERR_EXTENSION  => $LANG['upload_blocked'] ?? '',
		];
		$errors[] = $upload_errors[$upload['error'] ?? -1] ?? $LANG['upload_failed'] ?? '';
	} else {
		$json_string = file_get_contents($upload['tmp_name']);
		if ($json_string === false) {
			$errors[] = $LANG['upload_unreadable'] ?? '';
		} else {
			// Quick sanity check before handing to restore
			$decoded = json_decode($json_string, true);
			if (!is_array($decoded)) {
				$errors[] = ($LANG['upload_not_json'] ?? '') . ': ' . json_last_error_msg();
			} else {
				try {
					$oBack = new backup_db();
					$oBack->restore_from_json($json_string);
					$import_success = true;
				} catch (\Exception $e) {
					$errors[] = ($LANG['import_failed'] ?? '') . ': ' . $e->getMessage();
					error_log('JSON import error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
				}
			}
		}
	}
}

$bladeView->assign('backupActionToken', siNonce($backup_action));
$bladeView->assign('backupErrors',      $errors);
$bladeView->assign('importSuccess',     $import_success);
?>
