<?php

/** Queries for products. */

function getProduct($id, $domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."products WHERE id = :id and domain_id = :domain_id";
	$sth = dbQuery($sql, ':id', $id, ':domain_id', $domain_id);
	$product = $sth->fetch();
	if (!$product) return false;
	$product['wording_for_enabled'] = $product['enabled']==1?$LANG['enabled']:$LANG['disabled'];
	return $product;
}

function insertProduct($enabled=1,$visible=1, $domain_id='') {
    global $logger;
	$domain_id = domain_id::get($domain_id);
	$descTrim = trim((string) ($_POST['description'] ?? ''));
	if ($descTrim !== '' && productDescriptionExists($descTrim, null, $domain_id)) {
		return false;
	}

	if (isset($_POST['enabled'])) $enabled = $_POST['enabled'];
    //select all attributes
    $sql = "SELECT * FROM ".TB_PREFIX."products_attributes WHERE domain_id = :domain_id";
    $sth = dbQuery($sql, ':domain_id', $domain_id);
    $attributes = $sth->fetchAll();

	$logger->log('Attr: '.var_export($attributes,true), LegacyLogger::INFO);
    $attr = array();
    foreach($attributes as $k=>$v)
    {
    	$logger->log('Attr key: '.$k, LegacyLogger::INFO);
    	$logger->log('Attr value: '.var_export($v,true), LegacyLogger::INFO);
    	$logger->log('Attr set value: '.$k, LegacyLogger::INFO);
        if(($_POST['attribute'.$v['id']] ?? '') == 'true')
        {
            //$attr[$k]['attr_id'] = $v['id'];
            $attr[$v['id']] = $_POST['attribute'.$v['id']];
//            $attr[$k]['a$v['id']] = $_POST['attribute'.$v['id']];
        }

    }
	$logger->log('Attr array: '.var_export($attr,true), LegacyLogger::INFO);
	$notes_as_description = (($_POST['notes_as_description'] ?? '') == 'true' ? 'Y' : NULL) ;
    $show_description =  (($_POST['show_description'] ?? '') == 'true' ? 'Y' : NULL) ;
    $insert_default_tax_id = ($_POST['default_tax_id'] !== '' ? $_POST['default_tax_id'] : NULL);

	$sql = "INSERT into
		".TB_PREFIX."products
		(
			domain_id,
            description,
            unit_price,
            cost,
            reorder_level,
            custom_field1,
            custom_field2,
			custom_field3,
            custom_field4,
            notes,
            default_tax_id,
            enabled,
            visible,
            attribute,
            notes_as_description,
            show_description
		)
	VALUES
		(
			:domain_id,
			:description,
			:unit_price,
			:cost,
			:reorder_level,
			:custom_field1,
			:custom_field2,
			:custom_field3,
			:custom_field4,
			:notes,
			:default_tax_id,
			:enabled,
			:visible,
            :attribute,
            :notes_as_description,
            :show_description
		)";

	return dbQuery($sql,
		':domain_id',$domain_id,
		':description', $_POST['description'],
		':unit_price', $_POST['unit_price'],
		':cost', ($_POST['cost'] ?? '') !== '' ? $_POST['cost'] : NULL,
		':reorder_level', ($_POST['reorder_level'] ?? '') !== '' ? $_POST['reorder_level'] : NULL,
		':custom_field1', $_POST['custom_field1'],
		':custom_field2', $_POST['custom_field2'],
		':custom_field3', $_POST['custom_field3'],
		':custom_field4', $_POST['custom_field4'],
		':notes', "".$_POST['notes'],
		':default_tax_id', $insert_default_tax_id,
		':enabled', $enabled,
		':visible', $visible,
		':attribute', json_encode($attr),
		':notes_as_description', $notes_as_description,
		':show_description', $show_description
		);
}

function updateProduct($domain_id='') {

	$domain_id = domain_id::get($domain_id);
	$descTrim = trim((string) ($_POST['description'] ?? ''));
	$editId = (int) ($_GET['id'] ?? 0);
	if ($descTrim !== '' && $editId > 0 && productDescriptionExists($descTrim, $editId, $domain_id)) {
		return false;
	}

    //select all attributes
    $sql = "SELECT * FROM ".TB_PREFIX."products_attributes WHERE domain_id = :domain_id";
    $sth = dbQuery($sql, ':domain_id', $domain_id);
    $attributes = $sth->fetchAll();

    $attr = array();
    foreach($attributes as $k=>$v)
    {
        if(($_POST['attribute'.$v['id']] ?? '') == 'true')
        {
            $attr[$v['id']] = $_POST['attribute'.$v['id']];
        }

    }
	$notes_as_description = (($_POST['notes_as_description'] ?? '') == 'true' ? 'Y' : NULL) ;
    $show_description =  (($_POST['show_description'] ?? '') == 'true' ? 'Y' : NULL) ;
    $update_default_tax_id = ($_POST['default_tax_id'] !== '' ? $_POST['default_tax_id'] : NULL);

	// The form leaves these out when their setting is off, so keep what is saved
	$current = getProduct($editId, $domain_id);
	$cost = $_POST['cost'] ?? $current['cost'] ?? '';
	$reorder_level = $_POST['reorder_level'] ?? $current['reorder_level'] ?? '';
	$attribute = (getSystemDefaults($domain_id)['product_attributes'] ?? '') ? json_encode($attr) : ($current['attribute'] ?? null);

	$sql = "UPDATE ".TB_PREFIX."products
			SET
				description = :description,
				enabled = :enabled,
				default_tax_id = :default_tax_id,
				notes = :notes,
				custom_field1 = :custom_field1,
				custom_field2 = :custom_field2,
				custom_field3 = :custom_field3,
				custom_field4 = :custom_field4,
				unit_price = :unit_price,
				cost = :cost,
				reorder_level = :reorder_level,
                attribute = :attribute,
                notes_as_description = :notes_as_description,
                show_description = :show_description
			WHERE
				id = :id
			AND domain_id = :domain_id";

	return dbQuery($sql,
		':domain_id',$domain_id,
		':description', $_POST['description'],
		':enabled', $_POST['enabled'],
		':notes', $_POST['notes'],
		':default_tax_id', $update_default_tax_id,
		':custom_field1', $_POST['custom_field1'],
		':custom_field2', $_POST['custom_field2'],
		':custom_field3', $_POST['custom_field3'],
		':custom_field4', $_POST['custom_field4'],
		':unit_price', $_POST['unit_price'],
		':cost', $cost !== '' ? $cost : NULL,
		':reorder_level', $reorder_level !== '' ? $reorder_level : NULL,
		':attribute', $attribute,
		':notes_as_description', $notes_as_description,
		':show_description', $show_description,
		':id', $_GET['id']
		);
}

function getProducts($domain_id='') {
	global $LANG;
	global $db_server;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."products WHERE visible = 1 AND domain_id = :domain_id ORDER BY description";
	$sth = dbQuery($sql, ':domain_id', $domain_id);

	$products = null;

	for($i=0;$product = $sth->fetch();$i++) {
		
		if ($product['enabled'] == 1) {
			$product['enabled'] = $LANG['enabled'];
		} else {
			$product['enabled'] = $LANG['disabled'];
		}

		$products[$i] = $product;
	}

	return $products;
}

function getActiveProducts($domain_id='') {

	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."products WHERE enabled != 0 AND domain_id = :domain_id ORDER BY description";
	$sth = dbQuery($sql, ':domain_id',$domain_id);

	return $sth->fetchAll();
}

/**
 * Whether another product in this domain already has the same description (trimmed, case-insensitive).
 *
 * @param string $description
 * @param int|null $excludeProductId When set, ignore this product id (for edits).
 * @param string $domain_id
 */
function productDescriptionExists($description, $excludeProductId = null, $domain_id = '') {
	$domain_id = domain_id::get($domain_id);
	$norm = mb_strtolower(trim((string) $description), 'UTF-8');
	if ($norm === '') {
		return false;
	}
	$sql = "SELECT 1 FROM " . TB_PREFIX . "products
		WHERE domain_id = :domain_id AND LOWER(TRIM(description)) = :norm";
	$args = [':domain_id', $domain_id, ':norm', $norm];
	if ($excludeProductId !== null && (int) $excludeProductId > 0) {
		$sql .= " AND id <> :exclude_id";
		$args[] = ':exclude_id';
		$args[] = (int) $excludeProductId;
	}
	$sql .= " LIMIT 1";
	$sth = dbQuery($sql, ...$args);
	return (bool) ($sth && $sth->fetch());
}
