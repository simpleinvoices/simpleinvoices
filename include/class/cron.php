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
				$where = " AND $qtype LIKE :query ";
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
        global $db_server;
        // SQLite has no NOW(); keep semantics aligned with MySQL (BETWEEN + NULL end_date => unknown, row excluded).
        if ($db_server === 'mysql') {
            $cron_active_dates = 'NOW() BETWEEN cron.start_date AND cron.end_date';
        } elseif ($db_server === 'pgsql') {
            $cron_active_dates = 'CURRENT_DATE BETWEEN cron.start_date AND cron.end_date::date';
        } else {
            $cron_active_dates = "date('now') BETWEEN date(cron.start_date) AND date(cron.end_date)";
        }

        $sql = "SELECT
                  cron.*
                , cron.id as cron_id
                , iv.denorm_index_name as index_name
            FROM 
                ".TB_PREFIX."cron cron 
                INNER JOIN ".TB_PREFIX."invoices iv 
                    ON (cron.invoice_id = iv.id AND cron.domain_id = iv.domain_id)
            WHERE $cron_active_dates
        ";

        $sth = dbQuery($sql);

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

	public function run()
	{
        global $db;

        $today = date('Y-m-d');
        $cron = new cron();
        $data = $cron->select_crons_to_run();

        $return['cron_message'] ="Cron started";
        $number_of_crons_run = "0";

        $cron_log = new cronlog();
        $cron_log->run_date = $today;

        foreach ($data as $key=>$value)
        {
            $cron->domain_id     = $value['domain_id'];

            $cron_log->cron_id   = $value['id'];
            $cron_log->domain_id = $domain_id = $value['domain_id'];
            $check_cron_log      = $cron_log->check();        	

            $i="0";
            if ($check_cron_log == 0)
            {
				//only proceed if cron has not been run for today
                $run_cron   = false;
                $start_date = date('Y-m-d', strtotime( $value['start_date'] ) );
                $end_date   = $value['end_date'] ;

				// Seconds in a day = 60 * 60 * 24 = 86400
                $diff = number_format((strtotime($today) - strtotime($start_date)) / 86400, 0);
                

                //only check if diff is positive
                if (($diff >= 0) AND ($end_date =="" OR $end_date >= $today))
                {

                    if($value['recurrence_type'] == 'day')
                    {
                        $modulus = $diff % $value['recurrence'] ;
                        if($modulus == 0)
                        { 
                            $run_cron = true;
                        } else {
                            #$return .= "cron does not runs TODAY-days";

                        }

                    }

                    if($value['recurrence_type'] == 'week')
                    {
                        $period = 7 * $value['recurrence'];
                        $modulus = $diff % $period ;
                        if($modulus == 0)
                        { 
                            $run_cron = true;
                        } else {
                            #$return .= "cron is not runs TODAY-week";
                        }

                    }
                    if($value['recurrence_type'] == 'month')
                    {
                        $start_day   = date('d', strtotime( $value['start_date'] ) );
                        $start_month = date('m', strtotime( $value['start_date'] ) );
                        $start_year  = date('Y', strtotime( $value['start_date'] ) );
                        $today_day   = date('d');	
                        $today_month = date('m');	
                        $today_year  = date('Y'); 	

                        $months = ($today_month-$start_month)+12*($today_year-$start_year);
                        $modulus =  $months % $value['recurrence']  ;
                        if( ($modulus == 0) AND ( $start_day == $today_day ) )
                        { 
                            $run_cron = true;
                        } else {
                            #$return .= "cron is not runs TODAY-month";
                        }

                    }
                    if($value['recurrence_type'] == 'year')
                    {
                        $start_day = date('d', strtotime( $value['start_date'] ) );
                        $start_month = date('m', strtotime( $value['start_date'] ) );
                        $start_year = date('Y', strtotime( $value['start_date'] ) );
                        $today_day = date('d');	
                        $today_month = date('m');	
                        $today_year = date('Y'); 	

                        $years = $today_year-$start_year;
                        $modulus =  $years % $value['recurrence']  ;
                        if( ($modulus == 0) AND ( $start_day == $today_day ) AND  ( $start_month == $today_month ) )
                        { 
                            $run_cron = true;
                        } else {
                            #$return .= "cron is not runs TODAY-year";
                        }
                    }
                    //run the recurrence for this invoice
                    if ($run_cron)
                    {
                        $number_of_crons_run++;	
                        $return['cron_message_'.$value['cron_id']] = "Cron ID: ". $value['cron_id'] ." - Cron for ".$value['index_name']." with start date of ".$value['start_date'].", end date of ".$value['end_date']." where it runs each ".$value['recurrence']." ".$value['recurrence_type']." was run today :: Info diff=".$diff;
                        $i++;

                        $ni = new invoice();
                        $ni->id = $value['invoice_id'];
                        $ni->domain_id = $domain_id;
						// $domain_id gets propagated from invoice to be copied from
                        $new_invoice_id = $ni->recur();

                        //insert into cron_log date of run
                        //$cron_log = new cronlog();
                        //$cron_log->run_date = $today;
                        //$cron_log->domain_id = $domain_id;
                        //$cron_log->cron_id = $value['cron_id'];
                        $cron_log->insert();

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
        if ($number_of_crons_run  == '0')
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
