<?php

/** Queries for preferences, tax rates, custom fields and system defaults. */

function getPreference($id, $domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);
	$record = getGenericRecord('preferences', $id, $domain_id, 'pref_id');
	if (!$record) return false;
	$record['status_wording'] = $record['status']==1?$LANG['real']:$LANG['draft'];
	$record['enabled'] = $record['pref_enabled']==1?$LANG['enabled']:$LANG['disabled'];

	// Resolve currency sign/code/position from si_currency via currency_id
	if (!empty($record['currency_id'])) {
		require_once dirname(__DIR__) . '/class/siCurrencies.php';
		$currRow = siCurrencies::getById((int) $record['currency_id'], $domain_id);
		if ($currRow) {
			$record['currency_sign']     = $currRow['currency_sign'] ?? '';
			$record['currency_code']     = $currRow['currency_code'] ?? '';
			$record['currency_position'] = $currRow['currency_position'] ?? 'left';
		}
	}

	return $record;
}

function getTaxRate($id, $domain_id='') {
	global $LANG;
	$record = getGenericRecord('tax', $id, $domain_id, 'tax_id');
	if (!$record) return false;
	$record['enabled'] = $record['tax_enabled'] == 1 ? $LANG['enabled']:$LANG['disabled'];
	return $record;
}

function getPreferences($domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."preferences WHERE domain_id = :domain_id ORDER BY pref_description";
	$sth  = dbQuery($sql,':domain_id', $domain_id);

	$preferences = null;

	for($i=0;$preference = $sth->fetch();$i++) {

  		if ($preference['pref_enabled'] == 1) {
  			$preference['enabled'] = $LANG['enabled'];
  		} else {
  			$preference['enabled'] = $LANG['disabled'];
  		}

		$preferences[$i] = $preference;
	}

	return $preferences;
}

function getActiveTaxes($domain_id='') {
	global $LANG;
	global $db_server;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."tax WHERE tax_enabled != 0 and domain_id = :domain_id ORDER BY tax_description";
	$sth = dbQuery($sql, ':domain_id',$domain_id);

	$taxes = null;

	for($i=0;$tax = $sth->fetch();$i++) {
		if ($tax['tax_enabled'] == 1) {
			$tax['enabled'] = $LANG['enabled'];
		} else {
			$tax['enabled'] = $LANG['disabled'];
		}

		$taxes[$i] = $tax;
	}

	return $taxes;
}

function getActivePreferences($domain_id='') {

	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT p.*, c.currency_sign, c.currency_code, c.currency_position
		FROM ".TB_PREFIX."preferences p
		LEFT JOIN ".TB_PREFIX."currency c ON c.id = p.currency_id AND c.domain_id = p.domain_id
		WHERE p.pref_enabled != 0 AND p.domain_id = :domain_id
		ORDER BY p.pref_description";
	$sth  = dbQuery($sql, ':domain_id', $domain_id);

	return $sth->fetchAll();
}

function getCustomFieldLabels($domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."custom_fields WHERE domain_id = :domain_id ORDER BY cf_custom_field";
	$sth = dbQuery($sql,':domain_id',$domain_id);

	for($i=0;$customField = $sth->fetch();$i++) {
		$customFields[$customField['cf_custom_field']] = $customField['cf_custom_label'];

		if($customFields[$customField['cf_custom_field']] == null) {
			//If not set, don't show...
			$customFields[$customField['cf_custom_field']] = $LANG["custom_field"].' '.($i%4+1);
		}
	}

	return $customFields;
}

function getTaxTypes() {

	$types = array(
                    '%' => '%',
                    '$' => '$'
	);
	return $types;
}

function getTaxes($domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."tax WHERE domain_id = :domain_id ORDER BY tax_description";
	$sth = dbQuery($sql, ':domain_id', $domain_id);

	$taxes = null;

	for($i=0;$tax = $sth->fetch();$i++) {
		if ($tax['tax_enabled'] == 1) {
			$tax['enabled'] = $LANG['enabled'];
		} else {
			$tax['enabled'] = $LANG['disabled'];
		}

		$taxes[$i] = $tax;
	}

	return $taxes;
}

function getDefaultGeneric($param, $bool=true, $domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$settings = &$GLOBALS['si_request_cache']['settings'][$domain_id];
	if ($settings === null) {
		if (checkTableExists(TB_PREFIX."system_defaults") == false) {
			return $bool ? ($LANG['disabled'] ?? 'disabled') : null;
		}
		$sth = dbQuery("SELECT name, value FROM ".TB_PREFIX."system_defaults WHERE domain_id = :domain_id", ':domain_id', $domain_id);
		if (!$sth) {
			return $bool ? ($LANG['disabled'] ?? 'disabled') : null;
		}
		$settings = $sth->fetchAll(PDO::FETCH_KEY_PAIR);
	}
	if (!array_key_exists($param, $settings)) {
		return $bool ? ($LANG['disabled'] ?? 'disabled') : null;
	}
	return $bool ? ($settings[$param]==1?$LANG['enabled']:$LANG['disabled']) : $settings[$param];
}

function getDefaultCustomer($domain_id='') {

	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT c.name AS name FROM ".TB_PREFIX."customers c, ".TB_PREFIX."system_defaults s WHERE ( s.name = 'customer' AND ".si_sql_text("c.id")." = s.value AND c.domain_id = s.domain_id AND s.domain_id = :domain_id)";
	$sth = dbQuery($sql, ':domain_id', $domain_id);
	return $sth->fetch();
}

function getDefaultPaymentType($domain_id='') {

	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT p.pt_description AS pt_description FROM ".TB_PREFIX."payment_types p, ".TB_PREFIX."system_defaults s WHERE ( s.name = 'payment_type' AND ".si_sql_text("p.pt_id")." = s.value AND p.domain_id = s.domain_id AND s.domain_id = :domain_id)";
	$sth = dbQuery($sql,':domain_id', $domain_id);
	return $sth->fetch();
}

function getDefaultPreference($domain_id='') {

	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."preferences p, ".TB_PREFIX."system_defaults s WHERE ( s.name = 'preference' AND ".si_sql_text("p.pref_id")." = s.value AND p.domain_id = s.domain_id AND s.domain_id = :domain_id)";
	$sth = dbQuery($sql,':domain_id', $domain_id);
	return $sth->fetch();
}

function getDefaultBiller($domain_id='') {

	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT b.name AS name FROM ".TB_PREFIX."biller b, ".TB_PREFIX."system_defaults s WHERE ( s.name = 'biller' AND ".si_sql_text("b.id")." = s.value AND b.domain_id = s.domain_id AND s.domain_id = :domain_id)";
	$sth = dbQuery($sql,':domain_id', $domain_id);
	return $sth->fetch();
}

function getDefaultTax($domain_id='') {

	$domain_id = domain_id::get($domain_id);

	$sql = "SELECT * FROM ".TB_PREFIX."tax t, ".TB_PREFIX."system_defaults s WHERE s.name = 'tax' AND ".si_sql_text("t.tax_id")." = s.value AND t.domain_id = s.domain_id AND s.domain_id = :domain_id";
	$sth = dbQuery($sql,':domain_id',$domain_id);
	return $sth->fetch();
}

function getDefaultDelete() {
	return getDefaultGeneric('delete');
}

function getDefaultLogging() {
	return getDefaultGeneric('logging');
}

function getDefaultLoggingStatus() {
	return (getDefaultGeneric('logging', false) == 1);
}

function getDefaultInventory() {
	return getDefaultGeneric('inventory');
}

function getDefaultProductAttributes() {
	return getDefaultGeneric('product_attributes');
}

function getDefaultLanguage() {
	return getDefaultGeneric('language', false);
}

function getExtensionID($extension_name = "none", $domain_id='') {
	// Core is always id 0 when used for system_defaults (extensions table may only have core row)
	if ($extension_name === 'core') {
		$domain_id = domain_id::get($domain_id);
		$sql = "SELECT id FROM ".TB_PREFIX."extensions WHERE name = 'core' AND (domain_id = 0 OR domain_id = :domain_id) ORDER BY domain_id DESC LIMIT 1";
		$sth = dbQuery($sql, ':domain_id', $domain_id);
		$row = $sth ? $sth->fetch() : null;
		return $row ? (int)$row['id'] : 0;
	}
	$domain_id = domain_id::get($domain_id);
	$sql = "SELECT * FROM ".TB_PREFIX."extensions WHERE name = :extension_name AND (domain_id = 0 OR domain_id = :domain_id) ORDER BY domain_id DESC LIMIT 1";
	$sth = dbQuery($sql, ':extension_name', $extension_name, ':domain_id', $domain_id);
	$extension_info = $sth ? $sth->fetch() : null;
	if (!$extension_info) { return -2; }
	if ($extension_info['enabled'] == 0) { return -1; }
	return (int)$extension_info['id'];
}

function getSystemDefaults($domain_id='') {

	$domain_id = domain_id::get($domain_id);

	$cached = &$GLOBALS['si_request_cache']['defaults'][$domain_id];
	if ($cached !== null) {
		return $cached;
	}

	$db = new db();

    #get sql patch level - if less than 198 do sql with no exntesion table
    if ((checkTableExists(TB_PREFIX."system_defaults") == false))
    {
        return null;
    }
    if (getNumberOfDoneSQLPatches() < "198")
    {

        $sql_default  = "SELECT 
                                def.name,
                                def.value
                         FROM 
                            ".TB_PREFIX."system_defaults def";
        
        $sth = $db->query($sql_default);	

    }
    if (getNumberOfDoneSQLPatches() >= "198")
    {
        $sql_default  = "SELECT 
                                def.name,
                                def.value
                         FROM 
                            ".TB_PREFIX."system_defaults def
                         INNER JOIN
                             ".TB_PREFIX."extensions ext ON (def.domain_id = ext.domain_id)";
        $sql_default .= " WHERE enabled=1";
        $sql_default .= " AND ext.name = 'core'";
        $sql_default .= " AND def.domain_id = :domain_id";
        $sql_default .= " ORDER BY extension_id ASC";		// order is important for overriding settings

        // get all settings from default domain (0)
        //$sth = dbQuery($sql.$current_settings.$order, 'domain_id', 0) or die(htmlsafe(end($dbh->errorInfo())));

        $sth = $db->query($sql_default, ':domain_id', 0);	
	}

	$defaults = null;
	$default = null;

	while($default = $sth->fetch()) {
		$defaults[$default['name']] = $default['value'];
	}

    if (getNumberOfDoneSQLPatches() > "198")
    {
        $sql  = "SELECT def.name,def.value FROM ".TB_PREFIX."system_defaults def ";
		$sql .= " INNER JOIN ".TB_PREFIX."extensions ext ON (def.extension_id = ext.id)";
        $sql .= " WHERE enabled=1";
        $sql .= " AND def.domain_id = :domain_id";
        $sql .= " ORDER BY extension_id ASC";		// order is important for overriding settings

        // add all settings from current domain
        //$sth = dbQuery($sql.$current_settings.$order, 'domain_id', $auth_session->domain_id) or die(htmlsafe(end($dbh->errorInfo())));
        $sth = $db->query($sql, ':domain_id', $domain_id);
        $default = null;

        while($default = $sth->fetch()) {
            $defaults[$default['name']] = $default['value'];	// if setting is redefined, overwrite the previous value
        }
    }

	$cached = $defaults;
	return $defaults;

}

function updateDefault($name,$value,$extension_name="core") {

	global $db_server;
	$domain_id = domain_id::get();

	$extension_id = getExtensionID($extension_name);
	if (!($extension_id >= 0))
	{
		die(htmlsafe("Invalid extension name: ".$extension_name));
	}

	if ($db_server == 'mysql') {
		$sql = "INSERT INTO `".TB_PREFIX."system_defaults`
			(`name`, `value`, domain_id, extension_id)
			VALUES (:name, :value, :domain_id, :extension_id)
			ON DUPLICATE KEY UPDATE `value` = :value";
	} else {
		// PostgreSQL 9.5+ / SQLite 3.24+ upsert syntax
		$sql = "INSERT INTO ".TB_PREFIX."system_defaults
			(name, value, domain_id, extension_id)
			VALUES (:name, :value, :domain_id, :extension_id)
			ON CONFLICT (domain_id, name) DO UPDATE SET value = EXCLUDED.value";
	}

	if (dbQuery($sql,
		':value', $value,
		':domain_id', $domain_id,
		':name', $name,
		':extension_id', $extension_id
		)
	) return true;
	return false;
}

function insertTaxRate($domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$sql = "INSERT into ".TB_PREFIX."tax
				(domain_id, tax_description, tax_percentage, type,  tax_enabled)
			VALUES
				(:domain_id, :description, :percent, :type, :enabled)";

	$display_block = $LANG['save_tax_rate_success'];
	if (!(dbQuery($sql,
		':domain_id', $domain_id,
		':description', $_POST['tax_description'],
		':percent', $_POST['tax_percentage'],
		':type', $_POST['type'],
		':enabled', $_POST['tax_enabled']))) {
		$display_block = $LANG['save_tax_rate_failure'];
	}
	return $display_block;
}

function updateTaxRate($domain_id='') {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

	$sql = "UPDATE
				".TB_PREFIX."tax
			SET
				tax_description = :description,
				tax_percentage = :percentage,
				type = :type,
				tax_enabled = :enabled
			WHERE
				tax_id = :id
			AND domain_id = :domain_id
			";

	$display_block = $LANG['save_tax_rate_success'];
	if (!(dbQuery($sql,
		':description', $_POST['tax_description'],
	  	':percentage', $_POST['tax_percentage'],
	  	':enabled', $_POST['tax_enabled'],
	  	':id', $_GET['id'],
	  	':domain_id', $domain_id,
	  	':type', $_POST['type']

		))) {
		$display_block = $LANG['save_tax_rate_failure'];
	}
	return $display_block;
}

/**
* Function: get_custom_field_label
* 
* Prints the name of the custom field based on the input. If the custom field has not been defined by the user than use the default in the lang files
*
* Arguments:
* field		- The custom field in question
**/
function get_custom_field_label($field, $domain_id='')         {
	global $LANG;
	$domain_id = domain_id::get($domain_id);

    $sql =  "SELECT cf_custom_label FROM ".TB_PREFIX."custom_fields WHERE cf_custom_field = :field AND domain_id = :domain_id";
    $sth = dbQuery($sql, ':field', $field, ':domain_id', $domain_id);

    $cf = $sth->fetch();

    //grab the last character of the field variable
    $get_cf_number = $field[strlen($field)-1];    

    //if custom field is blank in db use the one from the LANG files
    if ($cf['cf_custom_label'] == null) {
       	$cf['cf_custom_label'] = $LANG['custom_field'] . $get_cf_number;
    }

    return $cf['cf_custom_label'];
}

function show_custom_field($custom_field,$custom_field_value,$permission,$css_class_tr,$css_class1,$css_class2,$td_col_span,$seperator) {

	$domain_id = domain_id::get();

	# get the last character of the $custom field - used to set the name of the field

	$custom_field_number =  substr($custom_field, -1, 1);

	#get the label for the custom field

	$display_block = "";

	$get_custom_label ="SELECT cf_custom_label FROM ".TB_PREFIX."custom_fields WHERE cf_custom_field = :field AND domain_id = :domain_id";
	$sth = dbQuery($get_custom_label, ':field', $custom_field, ':domain_id', $domain_id);

	while ($Array_cl = $sth->fetch()) {
                $has_custom_label_value = $Array_cl['cf_custom_label'];
	}
	/*if permision is write then coming from a new invoice screen show show only the custom field and have a label
	* if custom_field_value !null coming from existing invoice so show only the cf that they actually have
	*/	
	if ( (($has_custom_label_value != null) AND ( $permission == "write")) OR ($custom_field_value != null)) {

		$custom_label_value = htmlsafe(get_custom_field_label($custom_field));
		$custom_field_value = htmlsafe((string) $custom_field_value);

		if ($permission == "read") {
			$display_block = <<<EOD
			<div class="mb-2">
				<span class="text-secondary small">$custom_label_value$seperator</span>
				<div>$custom_field_value</div>
			</div>
EOD;
		}

		else if ($permission == "write") {
			$display_block = <<<EOD
			<div class="mb-3">
				<label class="form-label">$custom_label_value
					<a class="cluetip ms-1" href="#" rel="index.php?module=documentation&amp;view=view&amp;page=help_custom_fields" title="Custom Fields"><i class="ti ti-help"></i></a>
				</label>
				<input type="text" name="customField$custom_field_number" value="$custom_field_value" class="form-control" />
			</div>
EOD;
		}
	}
	return $display_block;
}
