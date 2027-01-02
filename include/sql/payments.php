<?php

/** Queries for payments, payment types and payment terms. */

function getPaymentTerms($domain_id='') {
	$domain_id = domain_id::get($domain_id);
	$sql = "SELECT * FROM ".TB_PREFIX."payment_terms WHERE domain_id = :domain_id ORDER BY sort_order ASC, term_id ASC";
	$sth = dbQuery($sql, ':domain_id', $domain_id);
	return $sth->fetchAll();
}

function getPaymentTerm($id, $domain_id='') {
	if ($id === null || $id === '' || (int)$id <= 0) {
		return false;
	}
	$domain_id = domain_id::get($domain_id);
	$sql = "SELECT * FROM ".TB_PREFIX."payment_terms WHERE term_id = :id AND domain_id = :domain_id";
	$sth = dbQuery($sql, ':id', (int)$id, ':domain_id', $domain_id);
	$row = $sth->fetch();
	return $row ?: false;
}

/**
 * @return list<string>
 */
function getPaymentTermCalcKindCodes(): array {
	return ['NET_DAYS', 'EOM', 'EOM_PLUS_DAYS', 'MFI_DAY'];
}

function paymentTermCodeExists(string $code, ?int $excludeTermId = null, $domain_id=''): bool {
	$domain_id = domain_id::get($domain_id);
	$sql = "SELECT 1 FROM ".TB_PREFIX."payment_terms WHERE term_code = :code AND domain_id = :domain_id";
	if ($excludeTermId !== null && $excludeTermId > 0) {
		$sql .= " AND term_id <> :tid";
		$sth = dbQuery($sql, ':code', $code, ':domain_id', $domain_id, ':tid', $excludeTermId);
	} else {
		$sth = dbQuery($sql, ':code', $code, ':domain_id', $domain_id);
	}
	return (bool) $sth->fetch();
}

/**
 * @param array{domain_id:int,term_code:string,term_label:string,calc_kind:string,param_int:int|null,sort_order:int} $row
 */
function insertPaymentTerm(array $row): bool {
	$code = $row['term_code'];
	$label = $row['term_label'];
	$kind = $row['calc_kind'];
	$param = $row['param_int'];
	$sort = (int) $row['sort_order'];
	$domain_id = domain_id::get($row['domain_id'] ?? '');

	$sql = "INSERT INTO ".TB_PREFIX."payment_terms (domain_id, term_code, term_label, calc_kind, param_int, sort_order)"
		." VALUES (:domain_id, :code, :label, :kind, :param, :sort)";
	return (bool) dbQuery($sql,
		':domain_id', $domain_id,
		':code', $code,
		':label', $label,
		':kind', $kind,
		':param', $param,
		':sort', $sort
	);
}

/**
 * @param array{term_code:string,term_label:string,calc_kind:string,param_int:int|null,sort_order:int} $row
 */
function updatePaymentTerm(int $termId, array $row, $domain_id=''): bool {
	$domain_id = domain_id::get($domain_id);
	$sql = "UPDATE ".TB_PREFIX."payment_terms SET"
		." term_code = :code,"
		." term_label = :label,"
		." calc_kind = :kind,"
		." param_int = :param,"
		." sort_order = :sort"
		." WHERE term_id = :id AND domain_id = :domain_id";
	return (bool) dbQuery($sql,
		':code', $row['term_code'],
		':label', $row['term_label'],
		':kind', $row['calc_kind'],
		':param', $row['param_int'],
		':sort', (int) $row['sort_order'],
		':id', $termId,
		':domain_id', $domain_id
	);
}

function deletePaymentTerm(int $termId, $domain_id=''): bool {
	if ($termId <= 0) {
		return false;
	}
	$domain_id = domain_id::get($domain_id);
	dbQuery(
		"UPDATE ".TB_PREFIX."preferences SET payment_term_id = NULL WHERE payment_term_id = :id AND domain_id = :domain_id",
		':id', $termId,
		':domain_id', $domain_id
	);
	dbQuery(
		"UPDATE ".TB_PREFIX."invoices SET payment_term_id = NULL WHERE payment_term_id = :id AND domain_id = :domain_id",
		':id', $termId,
		':domain_id', $domain_id
	);
	$sql = "DELETE FROM ".TB_PREFIX."payment_terms WHERE term_id = :id AND domain_id = :domain_id";
	return (bool) dbQuery($sql, ':id', $termId, ':domain_id', $domain_id);
}

function getPaymentType($id, $domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."payment_types WHERE pt_id = :id AND domain_id = :domain_id";
	$sth = dbQuery($sql, ':id', $id, ':domain_id',$domain_id);
	$paymentType = $sth->fetch();
	$paymentType['enabled'] = $paymentType['pt_enabled']==1?$LANG['enabled']:$LANG['disabled'];

	return $paymentType;
}

function getPayment($id, $domain_id='') {
	global $config;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT
		ap.*,
		c.id as customer_id,
		c.name AS customer,
		b.id as biller_id,
		b.name AS biller
	FROM ".TB_PREFIX."payment ap,
		 ".TB_PREFIX."invoices iv,
		 ".TB_PREFIX."customers c,
		 ".TB_PREFIX."biller b
	WHERE
		ap.ac_inv_id = iv.id
	AND iv.customer_id = c.id
	AND iv.biller_id = b.id
	AND ap.id = :id
	AND ap.domain_id = :domain_id";

	$sth = dbQuery($sql, ':id', $id, ':domain_id', $domain_id);
	$payment = $sth->fetch();
	$payment['date'] = siLocal::date($payment['ac_date']);
	return $payment;
}

function getPaymentTypes($domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."payment_types WHERE domain_id = :domain_id ORDER BY pt_description";
	$sth = dbQuery($sql, ':domain_id',$domain_id);

	$paymentTypes = null;

	for ($i=0;$paymentType = $sth->fetch();$i++) {
		if ($paymentType['pt_enabled'] == 1) {
			$paymentType['pt_enabled'] = $LANG['enabled'];
		} else {
			$paymentType['pt_enabled'] = $LANG['disabled'];
		}
		$paymentTypes[$i]=$paymentType;
	}

	return $paymentTypes;
}

function getActivePaymentTypes($domain_id='') {
	global $LANG;
	global $db_server;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."payment_types WHERE pt_enabled != 0 and domain_id = :domain_id ORDER BY pt_description";
	$sth = dbQuery($sql, ':domain_id', $domain_id);

	$paymentTypes = null;

	for ($i=0;$paymentType = $sth->fetch();$i++) {
		if ($paymentType['pt_enabled'] == 1) {
			$paymentType['pt_enabled'] = $LANG['enabled'];
		} else {
			$paymentType['pt_enabled'] = $LANG['disabled'];
		}
		$paymentTypes[$i]=$paymentType;
	}

	return $paymentTypes;
}
