<?php
class email_body {

	public $email_type;
	public $customer_name;
	public $invoice_name;
	public $biller_name;
	/** e.g. de_DE. Empty uses the current language. */
	public $language;

	public function create()
	{
		$lines = [
			si_lang_text('email_greeting', $this->language, $this->customer_name),
			si_lang_text('email_invoice_copy', $this->language, $this->invoice_name),
			si_lang_text('email_closing', $this->language),
			$this->biller_name,
		];

		return implode("\n<br />\n<br />\n", array_map(fn ($line) => htmlspecialchars((string) $line, ENT_QUOTES, 'UTF-8'), $lines));
	}

}
