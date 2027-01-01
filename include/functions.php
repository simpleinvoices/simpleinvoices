<?php
/*
* Script: functions.php
*	Contain all non db query functions used in Simple Invoices
*
* Authors:
*	- Justin Kelly
*
* License:
*	GNU GPL2 or above
*
* Date last edited:
*	Mon Oct 28 12:00:00 IST 2013
**/

function checkLogin() {
	if (!defined("BROWSE")) {
		echo "You Cannot Access This Script Directly, Have a Nice Day.";
		exit();
	}
}

/**
 * Abort with 403 if a record returned by a get*() function is empty (not found
 * or belongs to a different domain_id).  All get*() functions already filter by
 * the session domain_id in their WHERE clause, so an empty result means either
 * the record does not exist or the caller tried to access another tenant's data.
 *
 * @param mixed  $record  Return value from getInvoice(), getCustomer(), etc.
 */
function si_check_record_access($record): void {
	global $LANG;
	if (empty($record)) {
		header('HTTP/1.1 403 Forbidden');
		exit($LANG['denied_page'] ?? 'You are not allowed to view this page');
	}
}

/**
 * Deny access if the logged-in user is a customer or biller who does not own
 * the given invoice.  Also aborts if the invoice record is empty (not found /
 * wrong domain).  No-op for administrators and when auth is disabled.
 *
 * @param array|false $invoice  Row returned by getInvoice() / invoice::select()
 */
function si_check_invoice_access($invoice): void {
	si_check_record_access($invoice);
	global $auth_session;
	if (!isset($auth_session) || !is_object($auth_session)) return;
	$role = $auth_session->role_name ?? '';
	if ($role === 'customer') {
		if ((string)($invoice['customer_id'] ?? '') !== (string)$auth_session->user_id) {
			header('HTTP/1.1 403 Forbidden');
			die('Access denied: you do not have permission to view this invoice.');
		}
	} elseif ($role === 'biller') {
		if ((string)($invoice['biller_id'] ?? '') !== (string)$auth_session->user_id) {
			header('HTTP/1.1 403 Forbidden');
			die('Access denied: you do not have permission to view this invoice.');
		}
	}
}

/**
 * Per-line tax values from POST. Itemised/total invoices use tax_id[line][slot];
 * product_consulting use a single scalar tax_id for all lines.
 *
 * @param int|string $lineIndex
 * @return array
 */
function invoice_tax_ids_for_line_from_post($lineIndex) {
	if (!isset($_POST['tax_id'])) {
		return array();
	}
	$t = $_POST['tax_id'];
	if (is_array($t)) {
		if (!array_key_exists($lineIndex, $t)) {
			return array();
		}
		$row = $t[$lineIndex];
		if ($row === null || $row === '') {
			return array();
		}
		return is_array($row) ? $row : array($row);
	}
	return array($t);
}

function getLogoList() {
	$dirname = "./templates/invoices/logos";
	$allowed = ['jpg', 'png', 'jpeg', 'gif', 'webp'];
	$files   = [];
	$own     = 'logo_' . (int) domain_id::get() . '_';
	if (is_dir($dirname)) {
		foreach (new DirectoryIterator($dirname) as $fileInfo) {
			$name = $fileInfo->getFilename();
			if (preg_match('/^logo_\d+_[a-f0-9]{24}\./', $name) && !str_starts_with($name, $own)) {
				continue; // uploaded by another organisation
			}
			if ($fileInfo->isFile() && in_array(strtolower($fileInfo->getExtension()), $allowed, true)) {
				$files[] = $fileInfo->getFilename();
			}
		}
	}
	$s3Files = S3LogoStore::list((int) domain_id::get());
	foreach ($s3Files as $f) {
		$ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
		if (in_array($ext, $allowed, true)) {
			$files[] = $f;
		}
	}
	sort($files);
	return $files;
}

function getLogo($biller, $forPdf = false) {

	$url = getURL();

	if(!empty($biller['logo'])) {
		$file = basename($biller['logo']);
		if (is_file('./templates/invoices/logos/' . $file)) {
			return $url . '/templates/invoices/logos/' . rawurlencode($file);
		}
		// The PDF maker reads files and cannot log in to fetch a logo kept in S3.
		if ($forPdf && ($copy = S3LogoStore::localCopy((int) $biller['domain_id'], $file)) !== null) {
			return $url . '/' . $copy;
		}
		return $url."/index.php?module=billers&view=logo&id=".$biller['id'];
	}
	else {
		return $url."/templates/invoices/logos/_default_blank_logo.png";
	}
}

/**
* Function: get_custom_field_name
* 
* Used by manage_custom_fields to get the name of the custom field and which section it relates to (ie, biller/product/customer)
*
* Arguments:
* field         - The custom field in question
**/

function get_custom_field_name($field) {

    global $LANG;

		//grab the first character of the field variable
        $get_cf_letter = $field[0];
        //grab the last character of the field variable
       	$get_cf_number = $field[strlen($field)-1];
	
/*
	if ($get_cf_letter == "b") {
		$custom_field_name = $LANG['biller'];
	}
	if ($get_cf_letter == "c") {
		$custom_field_name = $LANG['customer'];
	}
	if ($get_cf_letter == "i") {
		$custom_field_name = $LANG['invoice'];
	}
	if ($get_cf_letter == "p") {
		$custom_field_name = $LANG['product'];
	}
*/

// functon to return false if invalid custom_field
	$custom_field_name = "";
	switch ($get_cf_letter) {
		case "b":  $custom_field_name = $LANG['biller'];	break;
		case "c":  $custom_field_name = $LANG['customer'];	break;
		case "i":  $custom_field_name = $LANG['invoice'];	break;
		case "p":  $custom_field_name = $LANG['products'];	break;
		default :  $custom_field_name = false;
	}
	//if (!$custom_field_name) $custom_field_name .= " :: " . $LANG["custom_field"] . " " . $get_cf_number ;
	$custom_field_name .= " :: " . $LANG["custom_field"] . " " . $get_cf_number ;

    return $custom_field_name;
}

function dropDown($choiceArray, $defVal) {

	$dropDown = '<select name="value" class="form-select">' . "\n";

	foreach ($choiceArray as $key => $value)
	{
		if ($key == $defVal) {
			$dropDown .= "\n" . '<option selected style="font-weight: bold" value="'.htmlspecialchars($key, ENT_QUOTES).'">'.$value.'</option>';
		} else {
			$dropDown .= "\n" . '<option value="'.htmlspecialchars($key, ENT_QUOTES).'">'.$value.'</option>';
		}
	}
	$dropDown .= "\n</select>";

	return $dropDown;
}

function simpleInvoicesError($type, $info1 = "", $info2 = "") 
{

    switch ($type)
    {

        case "notWriteable":

            $error = exit("
            <br />
            ===========================================<br />
            Simple Invoices error<br />
            ===========================================<br />
            The ".$info1." <b>".$info2."</b> has to be writeable");
        break;
        
        case "dbConnection":
        
            $error = exit("
            <br />
            ===========================================<br />
            Simple Invoices database connection problem<br />
            ===========================================<br />
            <br />
            Could not connect to the Simple Invoices database<br /><br />
            For information on how to fix this pease refer to the following database error: <br /> --> <b>$info1</b><br /><br />
            If this is an Access denied error please enter the correct database connection details config/config.php
            <br />
            <br />
            <b>Note:</b> If you are installing Simple Invoices please follow the below steps: 
            <br />1. Create a blank MySQL database
            <br />2. Enter the correct database connection details in the config/config.php file
            <br />3. Refresh this page
        
            <br />
            <br />
            ===========================================<br />
            ");
        break;

        case "PDO":
        
            $error = exit("
            <br />
            ===========================================<br />
            Simple Invoices - PDO problem<br />
            ===========================================<br />
            <br />
            PDO is not configured in your PHP installation.<br />  
            This means that Simple Invoices can't be used.<br /><br />

            To fix this please installed the pdo_mysql php extension.<br />
            If you are using a webhost please email them and get them to <br />
            install PDO for PHP with the MySQL extension<br /><br />
            ===========================================<br />
            ");
        break;

        case "sql":
        
            $error = exit("
            <br />
            ===========================================<br />
            Simple Invoices - SQL problem<br />
            ===========================================<br />
            <br />
            The following sql statement:<br />  
            ".$info2."<br /><br />

            had the following error code: ".$info1['1']."<br />
            with the message of:".$info1['2']."<br />
            <br />
            ===========================================<br />
            ");
        break;
        case "PDO_mysql_attr":
        
            $error = exit("
            <br />
            ===========================================<br />
            Simple Invoices - PDO - MySQL problem<br />
            ===========================================<br />
            <br />
            Your Simple Invoices installation can't use the<br />
            database settings 'database.utf8'.<br /><br />  

            To fix this please edit config/config.php and<br />
            set 'database.utf8' to 'false'<br />
            <br />
            ===========================================<br />
            ");
        break;

    }

    return $error;

}

function checkConnection() {
	global $dbh;
	global $db_server;
	
	if(!$dbh) {
		simpleInvoicesError("dbConnection",$db_server,$dbh->errorInfo());
	}
}

function getLangList() {
 $startdir = './lang/';
 $ignoredDirectory[] = '.';
 $ignoredDirectory[] = '..';
 $ignoredDirectory[] = '.svn';
  if (is_dir($startdir)){
      if ($dh = opendir($startdir)){
          while (($folder = readdir($dh)) !== false){
              if (!(array_search($folder,$ignoredDirectory) > -1)){
                if (filetype($startdir . $folder) == "dir"){
					  $folderList[] = $folder;
                  }
              }
          }
          closedir($dh);
      }
  }
  sort($folderList);
  return($folderList);
}

function sql2xml($sth, $count) {

	//you can choose any name for the starting tag
	$xml = ("<result>");
	$xml .= "<page>1</page>";
	$xml .= "<total>".$count."</total>";
	//while($row = $sth->fetch(PDO::FETCH_ASSOC) )
	foreach($sth as $row)
	{
		//count the no. of  columns in the table
		$fcount = count($row);

		$xml .= ("<tablerow>");
/*
		if(isset($actions))
		{
			$xml .= ("<actions><a href='index.php'>TEST</a>
</actions>");
		}	
*/
		//for($i=0; $i < $fcount; $i++)
		foreach($row as $key => $value)
		{
		//	$tag = mysql_field_name( $query4xml, $i );
		//	$xml .= ("<$tag>". $row[$i]. "</$tag>");
			$xml .= ("<$key>". htmlsafe($value). "</$key>");
		}
		$xml .= ("</tablerow>");
	}
	$xml .= ("</result>");

	return $xml;
}

/**
* Function: si_truncate
* 
* Trucate a given string
* 
* Parameters:
* string	- the string to truncate
* max		- the max length in characters to truncate the string to 
* rep		- characters to be added at end of truncated string

*
* Returns:
* The array sorted as you want
**/
function si_truncate($string, $max = 20, $rep = '')
{
    if (strlen($string) <= ($max + strlen($rep)))
    {
        return $string;
    }
    $leave = $max - strlen ($rep);
    return substr_replace($string, $rep, $leave);
}


/* Escapes HTML stuff */
function htmlsafe($str) {
#    if (get_magic_quotes_gpc())
#    {
#        return stripslashes(htmlentities($str, ENT_QUOTES, 'UTF-8'));
#    } else {
        return htmlentities($str, ENT_QUOTES, 'UTF-8');
#    }
}

/* Makes a string to be put inside a href="" safe */
function urlsafe($str) {
    $str = preg_replace('/[^a-zA-Z0-9@;:%_\+\.~#\?\/\=\&\/\-]/','',$str);
    if(preg_match('/^\s*javascript/i', $str)) //no javascript urls
    {
        return false;
    }
    $str = htmlsafe($str);
    return $str;
}

/* Sanitises HTML for output stuff */
function outhtml($html) {

    $config = HTMLPurifier_Config::createDefault();

    // configuration goes here:
    $config->set('Core.Encoding', 'UTF-8'); // replace with your encoding
    $config->set('HTML.Doctype', 'XHTML 1.0 Strict'); // replace with your doctype

    $purifier = new HTMLPurifier($config);
    return $purifier->purify($html);

}

//Generates a token to be used on forms that change something
function siNonce($action = false, $userid = false, $tickTock = false)
{
    global $config;
    global $auth_session;
    
    $tickTock = ($tickTock) ? $tickTock : floor(time()/$config->nonce->timelimit);
    
    if(!$userid)
    {
        $userid = $auth_session->id; 
    }
    
    // A per-session secret keeps tokens private even if nonce.key was left at its default.
    if (empty($_SESSION['si_nonce_secret'])) {
        $_SESSION['si_nonce_secret'] = bin2hex(random_bytes(32));
    }

    return hash_hmac('sha256', $tickTock.':'.$userid.':'.$action, $config->nonce->key.$_SESSION['si_nonce_secret']);
}

//Verify a nonce token
function verifySiNonce($hash, $action, $userid = false)
{
    global $config;
    
    $tickTock = floor(time()/$config->nonce->timelimit);
    if(is_string($hash) AND (hash_equals(siNonce($action, $userid), $hash) OR hash_equals(siNonce($action, $userid, $tickTock-1), $hash)))
    {
        return true;
    }
    
    //else
    return false;
}

//Put this before an action is commited make sure to put a unique $action
function requireCSRFProtection($action = 'all', $userid = false)
{
    verifySiNonce($_REQUEST['csrfprotectionbysr'] ?? '', $action, $userid) or die('CSRF Attack Detected');      
}

/**
 * Refuse requests that change data when another website sent them.
 * Requests with no browser headers at all (curl, scripts) cannot carry a victim's session, so they pass.
 */
function si_require_same_origin($module, $view): void
{
    $changesOnGet = ['cron/delete', 'cron/run', 'invoices/duplicate', 'api/recur'];
    if (!in_array("$module/$view", $changesOnGet, true)
        && (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || $module === 'api')) {
        return; // payment providers post to the api module from their own sites
    }

    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    if ($site === 'same-origin' || $site === 'none') {
        return;
    }
    $source = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    if ($site === '' && $source === '') {
        return;
    }
    $sourceHost = parse_url($source, PHP_URL_HOST);
    foreach ([$_SERVER['HTTP_HOST'] ?? '', si_request_public_http_host()] as $host) {
        if ($site !== 'cross-site' && $sourceHost && strcasecmp($sourceHost, (string) parse_url('http://' . $host, PHP_URL_HOST)) === 0) {
            return;
        }
    }
    header('HTTP/1.1 403 Forbidden');
    exit('This request came from another website and was blocked.');
}

function antiCSRFHiddenInput($action = 'all', $userid = false)
{
    return '<input type="hidden" name="csrfprotectionbysr" value="'.htmlsafe(siNonce($action, $userid)).'" />';
}

/**
 * Encode a grid cell as XML CDATA while keeping untrusted text inert when the
 * client renders the cell as HTML. Pass trusted HTML only for prebuilt action
 * controls whose dynamic values have already been escaped.
 */
function siGridXmlCell($value, bool $trustedHtml = false): string
{
	$content = (string) ($value ?? '');
	if (!$trustedHtml) {
		$content = htmlspecialchars($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
	return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $content) . ']]>';
}

/**
 * Invalidate all cached data for a domain: dashboard aggregates, invoice grid
 * pages, payment grid pages, and report pages.
 * Call this after any write that changes invoice or payment data.
 */
function dashboard_cache_clear(int $domain_id): void
{
    // Flat-dir caches keyed by domain prefix
    $targets = [
        './tmp/cache/dashboard'    => 'dash_' . $domain_id . '_*.json',
        './tmp/cache/invoices_xml' => 'inv_'  . $domain_id . '_*.xml',
        './tmp/cache/payments_xml' => 'pmt_'  . $domain_id . '_*.xml',
    ];
    foreach ($targets as $dir => $pattern) {
        if (! is_dir($dir)) {
            continue;
        }
        foreach (glob($dir . '/' . $pattern) ?: [] as $f) {
            @unlink($f);
        }
    }
    // Report caches live in their own per-domain subdirectory
    $rpt_dir = './tmp/cache/reports/' . $domain_id;
    if (is_dir($rpt_dir)) {
        foreach (glob($rpt_dir . '/*.json') ?: [] as $f) {
            @unlink($f);
        }
    }
}

/**
 * Load a cached report payload for the given report name, domain, and optional
 * request params.  Returns the cached assign array, or null on miss/expiry.
 * TTL is 5 minutes; also cleared on any invoice/payment write.
 */
function report_cache_get(string $name, int $domain_id, array $params = []): ?array
{
    $dir  = './tmp/cache/reports/' . $domain_id;
    $key  = md5(serialize($params));
    $file = $dir . '/' . $name . '_' . $key . '.json';
    if (file_exists($file) && (time() - filemtime($file)) < 300) {
        $data = json_decode(file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }
    return null;
}

/**
 * Persist a report's bladeView assigns to the file cache.
 */
function report_cache_set(string $name, int $domain_id, array $data, array $params = []): void
{
    $dir  = './tmp/cache/reports/' . $domain_id;
    if (! is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $key  = md5(serialize($params));
    $file = $dir . '/' . $name . '_' . $key . '.json';
    @file_put_contents($file, json_encode($data), LOCK_EX);
}
