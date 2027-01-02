<?php
// -Gates 5/5/2008 added domain_id to parameters
//stop the direct browsing to this file - let index.php handle which files get displayed
checkLogin();

# Deal with op and add some basic sanity checking

$op = $_POST['op'] ?? null;


#insert invoice_preference
if (  $op === 'insert_product_attribute' ) {

	$domain_id = domain_id::get();
	$sql = "INSERT into
		".TB_PREFIX."products_attributes
		(domain_id, name, type_id, enabled, visible)
	VALUES
		(
			:domain_id,
			:name,
			:type_id,
			:enabled,
			:visible
		 )";

	if (dbQuery($sql,
	  ':domain_id', $domain_id,
	  ':name', $_POST['name'],
	  ':type_id', $_POST['type_id'],
	  ':enabled', $_POST['enabled'],
	  ':visible', $_POST['visible']
	  )) {
		$saved = true;
		$display_block = $LANG['saved_successfully'] ?? '';
	} else {
		$saved = false;
		$display_block = $LANG['save_failed'] ?? '';
	}

	//header( 'refresh: 2; url=manage_preferences.php' );
	$refresh_total = "<meta http-equiv='refresh' content='2;url=index.php?module=product_attribute&amp;view=manage' />";

}

#edit preference

else if (  $op === 'edit_product_attribute' ) {

	if (isset($_POST['save_product_attribute'])) {
		$domain_id = domain_id::get();
		$sql = "UPDATE
				".TB_PREFIX."products_attributes
			SET
				name = :name,
				type_id = :type_id,
				enabled = :enabled,
				visible = :visible
			WHERE
				id = :id
			AND domain_id = :domain_id";

		if (dbQuery($sql,
		  ':name', $_POST['name'],
		  ':type_id', $_POST['type_id'],
		  ':enabled', $_POST['enabled'],
		  ':visible', $_POST['visible'],
		  ':id', (int)$_GET['id'],
		  ':domain_id', $domain_id))
	    {
			$saved = true;
			$display_block = $LANG['saved_successfully'] ?? '';
		} else {
			$saved = false;
			$display_block = $LANG['save_failed'] ?? '';
		}

		$refresh_total = "<meta http-equiv='refresh' content='2;url=index.php?module=product_attribute&amp;view=manage' />";

		}

	else if ($_POST['action'] == "Cancel") {

		//header( 'refresh: 0; url=manage_preferences.php' );
		$refresh_total = "<meta http-equiv='refresh' content='0;url=index.php?module=product_attribute&amp;view=manage' />";
	}
}


$refresh_total = isset($refresh_total) ? $refresh_total : '&nbsp';

$pageActive = "product_attribute_manage";
$bladeView->assign('pageActive', $pageActive);
$bladeView -> assign('active_tab', '#product');

$bladeView -> assign('saved', isset($saved) ? $saved : null);
$bladeView -> assign('display_block',$display_block);
$bladeView -> assign('refresh_total',$refresh_total);
?>
