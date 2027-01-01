<?php
/*
* Script: save.php
* 	Biller save page
*
* Authors:
*	 Justin Kelly, Nicolas Ruflin
*
* Last edited:
* 	 2007-07-19
*
* License:
*	 GPL v2 or above
*
* Website:
* 	http://www.simpleinvoices.org
 */

//stop the direct browsing to this file - let index.php handle which files get displayed
checkLogin();

# Deal with op and add some basic sanity checking

$op = $_POST['op'] ?? null;

# Handle logo file upload: S3 storage when configured, otherwise the logos folder
$logoError = '';
$uploadedFile = $_FILES['logo_file'] ?? null;
if ($uploadedFile && $uploadedFile['error'] !== UPLOAD_ERR_NO_FILE) {
	$types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
	$image = $uploadedFile['error'] === UPLOAD_ERR_OK ? @getimagesize($uploadedFile['tmp_name']) : false;
	$ext   = $types[$image[2] ?? 0] ?? null;
	$domain_id = (int) domain_id::get();
	if (in_array($uploadedFile['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $uploadedFile['size'] > 2 * 1024 * 1024) {
		$logoError = 'The logo was not saved because it is larger than 2MB.';
	} elseif ($ext === null) {
		$logoError = 'The logo was not saved because it is not a PNG, JPG, GIF or WebP image.';
	} elseif (S3LogoStore::isConfigured()) {
		try {
			$newLogo = S3LogoStore::upload($domain_id, $uploadedFile['tmp_name'], 'logo.' . $ext);
		} catch (Throwable $e) {
			error_log('Logo upload to S3 failed: ' . $e->getMessage());
			$newLogo = null;
		}
		if ($newLogo !== null) {
			// Delete old S3 logo if editing
			$oldLogo = $_POST['existing_logo'] ?? '';
			if ($op === 'edit_biller' && preg_match('/^[a-f0-9]{36}\.(png|jpg|jpeg|gif|webp)$/i', $oldLogo)) {
				S3LogoStore::delete($domain_id, $oldLogo);
			}
			$_POST['logo'] = $newLogo;
		} else {
			$logoError = 'The logo could not be saved to S3 storage. Check the S3 settings.';
		}
	} else {
		$newLogo = 'logo_' . $domain_id . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
		if (is_writable('./templates/invoices/logos') && move_uploaded_file($uploadedFile['tmp_name'], './templates/invoices/logos/' . $newLogo)) {
			$_POST['logo'] = $newLogo;
		} else {
			$logoError = 'The logo could not be saved. The web server needs permission to write to templates/invoices/logos.';
		}
	}
}

#insert biller

$saved = false;

if ( $op === 'insert_biller') {
	
	if (insertBiller()) {
 		$saved = true;
 		invoice_denorm::refreshAllForBiller((int) lastInsertId());
 	}
}

if ($op === 'edit_biller' ) {
	if (isset($_POST['save_biller']) && updateBiller()) {
		$saved = true;
		invoice_denorm::refreshAllForBiller((int) $_GET['id']);
	}
}


$bladeView -> assign('saved',$saved);
$bladeView -> assign('logoError', $logoError);

$bladeView -> assign('pageActive', 'biller');
$bladeView -> assign('active_tab', '#people');
