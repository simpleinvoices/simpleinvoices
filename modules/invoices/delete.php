<?php
/*
* Script: delete.php
* 	Do the deletion of an invoice page
*
* Authors:
*	 Justin Kelly, Nicolas Ruflin
*
* Last edited:
* 	 2007-07-27
*
* License:
*	 GPL v2 or above
*
* Website:
* 	https://simpleinvoices.org
*/
//stop the direct browsing to this file - let index.php handle which files get displayed
checkLogin();

#get the invoice id
$invoice_id = (int)$_GET['id'];
$invoice = getInvoice($invoice_id);
si_check_invoice_access($invoice);
$preference = getPreference($invoice['preference_id']);
$defaults = getSystemDefaults();
$invoicePaid = calc_invoice_paid($invoice_id);

$invoiceobj = new invoice();
$invoiceItems = $invoiceobj->getInvoiceItems($invoice_id);

$bladeView -> assign("invoice",$invoice);
$bladeView -> assign("preference",$preference);
$bladeView -> assign("defaults",$defaults);
$bladeView -> assign("invoicePaid",$invoicePaid);
$bladeView -> assign("invoiceItems",$invoiceItems);

/*If delete is disabled - dont allow people to view this page*/
if ( ($defaults['delete'] ?? '') != '1' ) {
	die('Invoice deletion has been disabled, you are not supposed to be here');
}


if ( ($_GET['stage'] == 2 ) AND ($_POST['doDelete'] == 'y') ) {
	$transaction = si_begin();
	$error = false;

    //delete line item taxes
	$invoiceobj = new invoice();
    $invoice_line_items = $invoiceobj->getInvoiceItems($invoice_id);

    foreach( $invoice_line_items as $key => $value)
    {
            //echo "line item id: ".$invoice_line_items[$key]['id']."<br />";
            delete('invoice_item_tax','invoice_item_id',$invoice_line_items[$key]['id']);
    }

	// Start by deleting the line items
	if (! delete('invoice_items','invoice_id',$invoice_id)) {
		$error = true;
	}

	//delete products from products table for total style
	if ($invoice['type_id'] == 1) 
	{
		// Refused while a copy of this invoice still uses the product, which is fine.
		if (! $error) {
			delete('products','id',$invoiceItems['0']['product']['id']);
		}
	}

	//delete the info from the invoice table
	if ($error || ! delete('invoices','id',$invoice_id)) {
		$error = true;
	} 
	if (si_finish($transaction, ! $error)) {
		dashboard_cache_clear((int) $auth_session->domain_id);
	}
	//TODO - what about the stuff in the products table for the total style invoices?
	echo "<meta http-equiv='refresh' content='2;URL=index.php?module=invoices&view=manage' />";

}

$bladeView -> assign('pageActive', 'invoice');
$bladeView -> assign('active_tab', '#money');
?>
