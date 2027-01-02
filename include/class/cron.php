<?php

// The autoloader looks for class files by name, and this one is named differently.
require_once __DIR__ . '/email/body.php';

class cron {
	
 	public $start_date;
 	public $domain_id;
	public $invoice_id;
	public $end_date;
	public $recurrence;
	public $recurrence_type;
	public $email_biller;
	public $email_customer;
	public $sort;
	public $id;

	public function __construct()
	{
		$this->domain_id = domain_id::get($this->domain_id);
	}

	public function insert()
	{

		$today = date('Y-m-d');

        
	    $sql = "INSERT INTO ".TB_PREFIX."cron (
				domain_id,
				invoice_id,
				start_date,
				end_date,
				recurrence,
				recurrence_type,
				email_biller,
				email_customer
		) VALUES (
				:domain_id,
				:invoice_id,
				:start_date,
				:end_date,
				:recurrence,
				:recurrence_type,
				:email_biller,
				:email_customer
		)";
        $sth = dbQuery($sql,
				':domain_id',$this->domain_id, 
				':invoice_id',$this->invoice_id,
				':start_date',$this->start_date,
				':end_date',$this->end_date,
				':recurrence',$this->recurrence,
				':recurrence_type',$this->recurrence_type,
				':email_biller',$this->email_biller,
				':email_customer',$this->email_customer
		);
        
 	    return $sth;

	}

	public function update()
	{
        
	    $sql = "UPDATE 
				".TB_PREFIX."cron 
			SET 
				invoice_id = :invoice_id,
				start_date = :start_date,
				end_date = :end_date,
				recurrence = :recurrence,
				recurrence_type = :recurrence_type,
				email_biller = :email_biller,
				email_customer = :email_customer
			WHERE 
				id = :id 
				AND 
				domain_id = :domain_id
		";
        $sth = dbQuery($sql,
				':id',$this->id, 
				':domain_id',$this->domain_id, 
				':invoice_id',$this->invoice_id,
				':start_date',$this->start_date,
				':end_date',$this->end_date,
				':recurrence',$this->recurrence,
				':recurrence_type',$this->recurrence_type,
				':email_biller',$this->email_biller,
				':email_customer',$this->email_customer
		);
        
 	    return $sth;
	}

	public function delete()
	{

	}

    public function select_all($type='', $dir='DESC', $rp='25', $page='1')
	{
		global $LANG;
		global $db_server;
		// These values become SQL LIMIT/OFFSET literals, so normalize them here.
		$rp = is_scalar($rp) ? max(1, min(500, (int) $rp)) : 25;
		$page = is_scalar($page) ? max(1, min(1000000, (int) $page)) : 1;
		$valid_search_fields = array('iv.id', 'b.name', 'cron.id', 'aging');

		/*SQL Limit - start*/
		$start = (($page-1) * $rp);
		$limit = "LIMIT ".$rp." OFFSET ".$start;
		/*SQL Limit - end*/

		/*SQL where - start*/

		$where = "";
		$query = $_POST['query'] ?? null;
		$qtype = $_POST['qtype'] ?? null;
		if ( ! (empty($qtype) || empty($query)) ) {
			if ( in_array($qtype, $valid_search_fields) ) {
				$where = " AND " . si_sql_search($qtype) . " ";
			} else {
				$qtype = null;
				$query = null;
			}
		}

		/*SQL where - end*/
		

		/*Check that the sort field is OK*/
		/* Map the requested sort column to a fixed, safe SQL expression.
		   Never interpolate the raw request value into ORDER BY (SQLi). */
		$validSortFields = array(
		    'id'             => 'cron.id',
		    'start_date'     => 'cron.start_date',
		    'end_date'       => 'cron.end_date',
		    'recurrence'     => 'cron.recurrence',
		    'email_biller'   => 'cron.email_biller',
		    'email_customer' => 'cron.email_customer',
		);
		$sort = $validSortFields[$this->sort] ?? 'cron.id';

		/* Constrain the sort direction to exactly ASC or DESC. */
		$dir = (strtoupper((string) $dir) === 'ASC') ? 'ASC' : 'DESC';

		if($type =="count" OR $type =="no_limit")
		{
		    //unset($limit);
		    $limit="";
		}


		$sql = "SELECT
				cron.*
                , cron.id as cron_id
                , iv.denorm_index_name as index_name
			FROM 
				".TB_PREFIX."cron cron 
				INNER JOIN ".TB_PREFIX."invoices iv 
					ON (cron.invoice_id = iv.id AND cron.domain_id = iv.domain_id)
			 WHERE 
				cron.domain_id = :domain_id
				$where
			ORDER BY
				$sort $dir
			$limit";

		if (empty($query)) {
			$sth = dbQuery($sql, ':domain_id', $this->domain_id);
		} else {
			$sth = dbQuery($sql, ':domain_id', $this->domain_id, ':query', "%$query%");
		}

		if($type =="count")
		{
			return count($sth->fetchAll());
		} else {
			return $sth->fetchAll();
		}
	}

    public function select_crons_to_run()
    {
        $today = date('Y-m-d');

        $sql = "SELECT
                  cron.*
                , cron.id as cron_id
                , iv.denorm_index_name as index_name
            FROM 
                ".TB_PREFIX."cron cron 
                INNER JOIN ".TB_PREFIX."invoices iv 
                    ON (cron.invoice_id = iv.id AND cron.domain_id = iv.domain_id)
            WHERE cron.start_date <= :today
              AND (cron.end_date IS NULL OR cron.end_date = '' OR cron.end_date >= :today2)
        ";

        $sth = dbQuery($sql, ':today', $today, ':today2', $today);

        return $sth->fetchAll();

    }

	public function select()
	{
		global $db_server;
		global $LANG;

		$sql = "SELECT
				cron.*
                , iv.denorm_index_name as index_name
			FROM 
				".TB_PREFIX."cron cron 
				INNER JOIN ".TB_PREFIX."invoices iv 
					ON (cron.invoice_id = iv.id AND cron.domain_id = iv.domain_id)
			WHERE cron.domain_id = :domain_id
			  AND cron.id = :id;";
		$sth = dbQuery($sql, ':domain_id', $this->domain_id, ':id', $this->id);

		return $sth->fetch();
	}

	private function getEmailSendAddresses($src_array, $customer_email, $biller_email)
	{
		$email_to_addresses = Array();
        if($src_array['email_customer'] == "1") 
			$email_to_addresses[] = $customer_email;
        if($src_array['email_biller'] == "1") 
			$email_to_addresses[] = $biller_email;
		return implode(";", $email_to_addresses);
	}

	/**
	 * Is an invoice that recurs every $every days, weeks, months or years due today?
	 * A monthly or yearly date that a shorter month does not have falls on that month's last day.
	 */
	public static function is_due(string $start, string $today, string $type, $every): bool
	{
		$start = new DateTimeImmutable(substr($start, 0, 10));
		$today = new DateTimeImmutable($today);
		if ($today < $start) {
			return false;
		}
		$every = max(1, (int) $every);
		if ($type === 'day' || $type === 'week') {
			return $start->diff($today)->days % ($type === 'week' ? 7 * $every : $every) === 0;
		}
		$months = 12 * ($today->format('Y') - $start->format('Y')) + $today->format('n') - $start->format('n');
		$day = min((int) $start->format('j'), (int) $today->format('t'));
		return ($type === 'month' || $type === 'year')
			&& $months % ($type === 'year' ? 12 * $every : $every) === 0
			&& (int) $today->format('j') === $day;
	}

	public function run()
	{
        global $db;

        $today = date('Y-m-d');
        $cron = new cron();
        $data = $cron->select_crons_to_run();

        $return['cron_message'] ="Cron started";
        $number_of_crons_run = 0;
        $i = 0;
        $domain_id = $this->domain_id;

        $cron_log = new cronlog();
        $cron_log->run_date = $today;

        foreach ($data as $key=>$value)
        {
            $cron->domain_id     = $value['domain_id'];

            $cron_log->cron_id   = $value['id'];
            $cron_log->domain_id = $domain_id = $value['domain_id'];
            $check_cron_log      = $cron_log->check();        	

            if ($check_cron_log == 0)
            {
				//only proceed if cron has not been run for today
                $end_date = (string) $value['end_date'];
                $diff = (int) round((strtotime($today) - strtotime(substr($value['start_date'], 0, 10))) / 86400);

                if ($diff >= 0 && ($end_date === '' || $end_date >= $today))
                {
                    $run_cron = self::is_due($value['start_date'], $today, $value['recurrence_type'], $value['recurrence']);

                    //run the recurrence for this invoice
                    if ($run_cron)
                    {
                        $ni = new invoice();
                        $ni->id = $value['invoice_id'];
                        $ni->domain_id = $domain_id;
                        // Save the invoice and the record of it together, so that it is never made twice.
                        $transaction = si_begin();
                        $new_invoice_id = $ni->recur();
                        if (!si_finish($transaction, $new_invoice_id && $cron_log->insert())) {
                            $return['cron_message_'.$value['cron_id']] = "Cron ID: ". $value['cron_id'] ." - The invoice could not be created. See tmp/log/php.log";
                            continue;
                        }
                        dashboard_cache_clear((int) $domain_id);

                        $number_of_crons_run++;
                        $return['cron_message_'.$value['cron_id']] = "Cron ID: ". $value['cron_id'] ." - Cron for ".$value['index_name']." with start date of ".$value['start_date'].", end date of ".$value['end_date']." where it runs each ".$value['recurrence']." ".$value['recurrence_type']." was run today :: Info diff=".$diff;
                        $i++;

                        ## email the people
                        
						$invoiceobj = new invoice();
                        $invoice= $invoiceobj->select($new_invoice_id, $domain_id);
                        $preference = getPreference($invoice['preference_id'], $domain_id);
                        $biller = getBiller($invoice['biller_id'], $domain_id);
                        $customer = getCustomer($invoice['customer_id'], $domain_id);
                        #print_r($customer);
                        #create PDF nameVj
                        $spc2us_pref = str_replace(" ", "_", $invoice['index_name']);
                        $pdf_file_name_invoice = $spc2us_pref.".pdf";
                            
                            
                        // email invoice
                        if( ($value['email_biller'] == "1") OR ($value['email_customer'] == "1") )
                        {
                            $export = new export();
                            $export -> domain_id = $domain_id;
                            $export -> format = "pdf";
                            $export -> file_location = 'file';
                            $export -> module = 'invoice';
                            $export -> id = $invoice['id'];
                            $export -> execute();

                            #$attachment = file_get_contents('./tmp/cache/' . $pdf_file_name);
                            $email = new email();
                            $email -> domain_id = $domain_id;
                            $email -> format = 'cron_invoice';
                            $email -> language = $preference['language'] ?: getDefaultGeneric('language', false, $domain_id);

                                $email_body = new email_body();
                                $email_body->email_type = 'cron_invoice';
                                $email_body->language = $email->language;
                                $email_body->customer_name = $customer['name'];
                                $email_body->invoice_name = $invoice['index_name'];
                                $email_body->biller_name = $biller['name'];
                            
                            $email -> notes = $email_body->create();
                            $email -> from = $biller['email'];
                            $email -> from_friendly = $biller['name'];
							$email -> to = $this->getEmailSendAddresses($value, $customer['email'], $biller['email']);
                            $email -> invoice_name = $invoice['index_name'];
                            $email -> subject = $email->set_subject();
                            $email -> attachment = $pdf_file_name_invoice;
                            $return['email_message'] = $email -> send ();

                        }

                    } else {

                        //cron not run for this cron_id
                        $return['cron_message_'.$value['cron_id']] = "Cron ID: ". $value['cron_id'] ." NOT RUN: Cron for ".$value['index_name']." with start date of ".$value['start_date'].", end date of ".$value['end_date']." where it runs each ".$value['recurrence']." ".$value['recurrence_type']." did not recur today :: Info diff=".$diff;

                    }

                } else {		

                        //days diff is negative - whats going on
                        $return['cron_message_'.$value['cron_id']] = "Cron ID: ". $value['cron_id'] ." NOT RUN: - Not cheduled for today - Cron for ".$value['index_name']." with start date of ".$value['start_date'].", end date of ".$value['end_date']." where it runs each ".$value['recurrence']." ".$value['recurrence_type']." did not recur today :: Info diff=".$diff;
                }
            } else {
                // cron has already been run for that cron_id today
                   $return['cron_message_'.$value['cron_id']] = "Cron ID: ".$value['cron_id']." - Cron has already been run for domain: ".$domain_id." for the date: ".$today." for invoice ".$value['invoice_id'];
                   $return['email_message'] = "";

            }
        }

        // no crons scheduled for today	
        if ($number_of_crons_run === 0)
        {
            $return['id'] = $i;
            $return['cron_message'] = "No invoices recurred for this cron run for domain: ".$domain_id." for the date: ".$today;
            $return['email_message'] = "";
        }
        //insert into cron_log date of run
        /*
		    $cron_log = new cronlog();
            $cron_log->run_date = $today;
            $cron_log->domain_id = $domain_id;
            $cron_log->insert();
        */

    /*
    * If you want to get an email once cron has been run edit the below details
    *
    */
    /*
        $email = new email();
        $email -> format = 'cron';
        #$email -> notes = $return;
        $email -> from = "simpleinvoices@localhost";
        $email -> from_friendly = "Simple Invoices - Cron";
        $email -> to = "simpleinvoices@localhost";
        #$email -> bcc = $_POST['email_bcc'];
        $email -> subject = "Cron for Simple Invoices has been run for today:";
        $email -> send ();
    */

        return $return;
        
    }

}
