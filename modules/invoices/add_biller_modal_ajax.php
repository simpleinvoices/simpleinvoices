<?php
checkLogin();

$name = trim($_POST['name'] ?? '');
if ($name === '') {
	if (ob_get_length()) {
		ob_clean();
	}
	header('Content-Type: application/json');
	echo json_encode(['success' => false, 'error' => $LANG['name_required'] ?? '']);
	exit;
}

if (billerNameExists($name)) {
	if (ob_get_length()) {
		ob_clean();
	}
	header('Content-Type: application/json');
	echo json_encode([
		'success' => false,
		'error' => $LANG['duplicate_biller_name'] ?? 'A biller with this name already exists.',
	]);
	exit;
}

$_POST['name']            = $name;
$_POST['email']           = trim($_POST['email'] ?? '');
$_POST['phone']           = trim($_POST['phone'] ?? '');

$ok    = (bool) insertBiller();
$newId = $ok ? (int) lastInsertId() : 0;
if ($ok && $newId > 0) {
	invoice_denorm::refreshAllForBiller($newId);
}

if (ob_get_length()) {
	ob_clean();
}
header('Content-Type: application/json');
if ($newId > 0) {
	$stmt = dbQuery('SELECT biller_invoice_prefix FROM ' . TB_PREFIX . 'biller WHERE id = :id AND domain_id = :domain_id',
		':id', $newId, ':domain_id', $auth_session->domain_id);
	$row = $stmt->fetch(PDO::FETCH_ASSOC);
	echo json_encode(['success' => true, 'id' => $newId, 'name' => $name, 'biller_invoice_prefix' => $row['biller_invoice_prefix'] ?? '']);
} else {
	echo json_encode(['success' => false, 'error' => $LANG['save_failed'] ?? '']);
}
exit;
