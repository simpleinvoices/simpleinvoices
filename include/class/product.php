<?php

class product
{
	public $domain_id;
    
	public function __construct()
	{
		$this->domain_id = domain_id::get($this->domain_id);
	}

    public function count()
    {

         $sql = "SELECT count(id) as count FROM ".TB_PREFIX."products WHERE domain_id = :domain_id ORDER BY id";
         $sth  = dbQuery($sql,':domain_id',$this->domain_id);
 
         return $sth->fetch();

    }

    public function get_all()
    {

         $sql = "SELECT * FROM ".TB_PREFIX."products WHERE domain_id = :domain_id AND visible = 1 ORDER BY description, id";
         $sth  = dbQuery($sql,':domain_id',$this->domain_id);
 
         return $sth->fetchAll();

    }

    public function get($id)
    {

         $sql = "SELECT * FROM ".TB_PREFIX."products WHERE domain_id = :domain_id AND id = :id";
         $sth  = dbQuery($sql,':domain_id',$this->domain_id, ':id',$id);
 
         return $sth->fetch();

    }

    public function select_all($type='', $dir, $sort, $rp, $page )
    {
        // LIMIT/OFFSET cannot use bound placeholders on every supported driver.
        $rp = is_scalar($rp) ? max(1, min(500, (int) $rp)) : 25;
        $page = is_scalar($page) ? max(1, min(1000000, (int) $page)) : 1;

        $valid_search_fields = array('id', 'description', 'unit_price');

        if (intval($rp) != $rp) {
            $rp = 25;
        }
        /*SQL Limit - start*/
        $start = (($page-1) * $rp);
        $limit = "LIMIT $rp OFFSET $start";

        if ($type == "count") {
            $limit = '';
        }
        /*SQL Limit - end*/

        if (!preg_match('/^(asc|desc)$/iD', $dir)) {
            $dir = 'DESC';
        }

        $where = "";
        $query = $_REQUEST['query'] ?? null;
        $qtype = $_REQUEST['qtype'] ?? null;
        if ( ! (empty($qtype) || empty($query)) ) {
            if ( in_array($qtype, $valid_search_fields) ) {
                $where = " AND " . si_sql_search("p.$qtype") . " ";
            } else {
                $qtype = null;
                $query = null;
            }
        }

        /*Check that the sort field is OK*/
        $validFields = array('id', 'description', 'unit_price', 'enabled');

        $sortMap = ['id' => 'p.id', 'description' => 'p.description', 'unit_price' => 'p.unit_price', 'enabled' => 'p.enabled'];
        $sort = is_string($sort) ? ($sortMap[$sort] ?? 'p.id') : 'p.id';

        // Choose the page first, so that sales and stock are added up only for the products on it.
        $sold = "SELECT SUM(ii.quantity) FROM ".TB_PREFIX."invoice_items ii
                    JOIN ".TB_PREFIX."invoices inv ON (inv.id = ii.invoice_id AND inv.domain_id = ii.domain_id)
                    WHERE inv.denorm_preference_status = 1 AND ii.product_id = p.id AND ii.domain_id = p.domain_id";
        $stock = "SELECT SUM(stk.quantity) FROM ".TB_PREFIX."inventory stk
                    WHERE stk.product_id = p.id AND stk.domain_id = p.domain_id";

        $sql = "SELECT x.*, (x.qty_in - x.qty_out) AS quantity FROM (
                    SELECT p.id, p.description, p.unit_price, p.enabled,
                        COALESCE(p.reorder_level, 0) AS reorder_level,
                        COALESCE(($sold), 0) AS qty_out,
                        COALESCE(($stock), 0) AS qty_in
                    FROM (
                        SELECT p.id, p.domain_id, p.description, p.unit_price, p.enabled, p.reorder_level
                        FROM ".TB_PREFIX."products p
                        WHERE p.visible = 1 AND p.domain_id = :domain_id $where
                        ORDER BY $sort $dir, p.id $dir
                        $limit
                    ) p
                ) x
                ORDER BY ".str_replace('p.', 'x.', $sort)." $dir, x.id $dir";

        $binds = empty($query) ? [] : [':query', "%$query%"];
        if ($type === 'grid_total') {
            return dbQuery("SELECT COUNT(*) FROM ".TB_PREFIX."products p WHERE p.visible = 1 AND p.domain_id = :domain_id $where",
                ':domain_id', $this->domain_id, ...$binds);
        }

        return dbQuery($sql, ':domain_id', $this->domain_id, ...$binds);
    }

}
