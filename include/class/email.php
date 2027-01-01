<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class email
{
	public $format;

	public $notes;

	public $file_location;
	public $attachment;
	#ublic $module;
	public $id;
	public $start_date;
	public $end_date;
	public $biller_id;
	public $customer_id;
	public $domain_id;
	/** Language of the text the customer gets, e.g. de_DE. Empty uses the current one. */
	public $language;

	function send()
	{
		global $config, $language;
		
		// A message with no text cannot be sent
		if (trim(html_entity_decode(strip_tags((string) $this->notes, '<img>')), " \t\r\n\u{A0}") === '') {
			$this->notes = si_lang_text($this->format === 'statement' ? 'email_default_message_statement' : 'email_default_message_invoice', $this->language);
		}

		$mail = new PHPMailer(true);
		$mail->CharSet = PHPMailer::CHARSET_UTF8;
		$mail->setLanguage((string) $language); // for errors

		try {
			// Server settings
			if($config->email->use_local_sendmail == false) {
				$mail->isSMTP();
				$mail->Host = $config->email->host;
				
				if($config->email->smtp_auth == true) {
					$mail->SMTPAuth = true;
					$mail->Username = $config->email->username;
					$mail->Password = $config->email->password;
					
					// Handle SSL/TLS encryption
					if ($config->email->secure == 'ssl') {
						$mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
					} elseif ($config->email->secure == 'tls') {
						$mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
					}
					
					$mail->Port = $config->email->smtpport;
				}
				
				//Custom connection options for self-signed certificates
				$mail->SMTPOptions = array(
					'ssl' => array(
						'verify_peer' => false,
						'verify_peer_name' => false,
						'allow_self_signed' => true
					)
				);
			}

			$mail->isHTML(true);
			$mail->Subject = $this->subject;
			$mail->msgHTML($this->notes);
			$mail->setFrom($this->from, $this->from_friendly);

			$to_addresses = preg_split('/\s*[,;]\s*/', $this->to);
			if (!empty($to_addresses)) {
				foreach ($to_addresses as $to) {
					$mail->addAddress($to);
				}
			}
			if (!empty($this->bcc)) {
				$bcc_addresses = preg_split('/\s*[,;]\s*/', $this->bcc);
				foreach ($bcc_addresses as $bcc) {
					$mail->addBCC($bcc);
				}
			}

			// Add attachments
			if($this->attachment)
			{
				$mail->addAttachment('./tmp/cache/'.$this->attachment);
			}
			
			$mail->send();

		} catch (Exception $e) {
			echo '<strong>' . si_lang_text('email_failed') . '</strong> ' . $e->getMessage();
			exit;
		}

		// Remove temp invoice
		if ($this->attachment) {
			unlink("./tmp/cache/$this->attachment");
		}

		switch ($this->format)
		{
			case "invoice":
				{

					// Create success message
					$message  = "<meta http-equiv=\"refresh\" content=\"2;URL=index.php?module=invoices&amp;view=manage\">";
					$message .= "<br />" . si_lang_text('email_sent', null, $this->attachment);

					break;
				}	
			case "statement":
				{

					// Create success message
					$message  = "<meta http-equiv=\"refresh\" content=\"2;URL=index.php?module=statement&amp;view=index\">";
					$message .= "<br />" . si_lang_text('email_sent', null, $this->attachment);

					break;
				}	
			case "cron":
				{

					// Create success message
					$message .= "<br />Cron email for today has been sent";

					break;
				}
			case "cron_invoice":
			default:
				{

					// Create success message
					$message = si_lang_text('email_sent', null, $this->attachment);

					break;

				}	
		}	



		return $message;
	}

	public function set_subject($type='')
	{

		switch ($type)
		{
			case "invoice_eway":
				{

					$message = "$this->invoice_name ready for automatic credit card payment";

					break;
				}	
			case "invoice_eway_receipt":
				{

					$message = "$this->invoice_name secure credit card payment successful";

					break;
				}	
			case "invoice_receipt":
				{

					$message = "$this->attachment has been emailed";

					break;
				}	
			case "invoice":
			default:
				{

					$message = si_lang_text('email_subject_invoice', $this->language, $this->invoice_name, $this->from_friendly);

					break;
				}	
		}    

		return $message;
	}

	public function get_admin_email()
	{

		global $db;
		$domain_id = domain_id::get($this->domain_id);

		$sql = "SELECT u.email 
				FROM ".TB_PREFIX."user u 
					LEFT JOIN ".TB_PREFIX."user_role r 
						ON (u.role_id = r.id) 
				WHERE r.name = 'administrator' 
					AND domain_id = :domain_id 
				LIMIT 1
		";
        $sth  = dbQuery($sql,':domain_id',$domain_id);
 
        return $sth->fetchColumn();

	}

}