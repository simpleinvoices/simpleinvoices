<?php


//stop the direct browsing to this file - let index.php handle which files get displayed
checkLogin();

$maxInvoice = maxInvoice();

jsBegin();
jsFormValidationBegin("frmpost");
#jsValidateifNum("ac_inv_id",$LANG['invoice_id']);
#jsPaymentValidation("ac_inv_id",$LANG['invoice_id'],1,$maxInvoice['maxId']);
jsValidateifNum("ac_amount",$LANG['amount']);
jsValidateifNum("ac_date",$LANG['date']);
jsFormValidationEnd();
jsEnd();


/* end validataion code */

$today = date("Y-m-d");

$master_invoice_id = $_GET['id'];
$invoice = null;

if(isset($_GET['id'])) {
	$invoiceobj = new invoice();
	$invoice = $invoiceobj->select($master_invoice_id);
} else {
	// Only for the currency shown until an invoice is chosen
	$invoice = dbQuery("SELECT * FROM ".TB_PREFIX."invoices WHERE domain_id = :domain_id ORDER BY id LIMIT 1", ':domain_id', domain_id::get())->fetch();
}
$customer = getCustomer($invoice['customer_id']);
$biller = getBiller($invoice['biller_id']);
$preference = getPreference($invoice['preference_id']);
$defaults = getSystemDefaults();
$pt = getPaymentType($defaults['payment_type']);

$paymentTypes = getActivePaymentTypes();

$bladeView -> assign("paymentTypes",$paymentTypes);
$bladeView -> assign("defaults",$defaults);
$bladeView -> assign("biller",$biller);
$bladeView -> assign("customer",$customer);
$bladeView -> assign("preference",$preference);
$bladeView -> assign("invoice",$invoice);
$bladeView -> assign("today",$today);

$bladeView -> assign('pageActive', 'payment');
$subPageActive =  "payment_process" ;
$bladeView -> assign('subPageActive', $subPageActive);
$bladeView -> assign('active_tab', '#money');
?>
