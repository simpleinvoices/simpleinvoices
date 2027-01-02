<?php

/**
 * Denormalised invoice list columns (see sql patches: denorm_* on si_invoices / si_payment).
 * Templates and detailed views should continue to compute totals from line items + payments for accuracy.
 */
class invoice_denorm
{
    /**
     * Recompute denormalised columns for one invoice from line items, payments, biller, customer, preference.
     */
    public static function refreshForInvoice(int $invoiceId, $domainId = null): void
    {
        if ($invoiceId > 0) {
            self::refresh('id', $invoiceId, $domainId, true);
        }
    }

    /** Update the biller's name and number prefix on all of its invoices. */
    public static function refreshAllForBiller(int $billerId, $domainId = null): void
    {
        self::refresh('biller_id', $billerId, $domainId, false);
    }

    public static function refreshAllForCustomer(int $customerId, $domainId = null): void
    {
        self::refresh('customer_id', $customerId, $domainId, false);
    }

    public static function refreshAllForPreference(int $prefId, $domainId = null): void
    {
        self::refresh('preference_id', $prefId, $domainId, false);
    }

    public static function rebuildDomain($domainId = null): void
    {
        $domainId = domain_id::get($domainId);
        self::refresh('domain_id', $domainId, $domainId, true);
    }

    /**
     * Refresh every invoice where $column = $value, with one set of queries however many there are.
     *
     * @param string $column trusted column name of si_invoices
     */
    private static function refresh(string $column, $value, $domainId, bool $totals): void
    {
        $domainId = domain_id::get($domainId);
        $t = TB_PREFIX . 'invoices';
        $where = "domain_id = :domain_id AND $column = :value";
        $binds = [':domain_id', $domainId, ':value', $value];

        $prefIds = dbQuery("SELECT DISTINCT preference_id FROM $t WHERE $where", ...$binds)->fetchAll(PDO::FETCH_COLUMN);
        if (!$prefIds) {
            return;
        }

        if ($totals) {
            dbQuery("UPDATE $t SET
                    denorm_invoice_total = COALESCE((SELECT SUM(ii.total) FROM " . TB_PREFIX . "invoice_items ii
                        WHERE ii.invoice_id = $t.id AND ii.domain_id = $t.domain_id), 0),
                    denorm_amount_paid = COALESCE((SELECT SUM(ap.ac_amount) FROM " . TB_PREFIX . "payment ap
                        WHERE ap.ac_inv_id = $t.id AND ap.domain_id = $t.domain_id), 0)
                WHERE $where", ...$binds);
            dbQuery("UPDATE $t SET denorm_amount_owing = ROUND(denorm_invoice_total - denorm_amount_paid, 6) WHERE $where", ...$binds);
        }

        foreach ($prefIds as $prefId) {
            self::refreshNames("$where AND preference_id = :pref", [...$binds, ':pref', $prefId], $prefId, $domainId);
        }

        self::syncPayments($column, $value, $domainId);
    }

    /** Names, number, status and currency of invoices that share a preference. */
    private static function refreshNames(string $where, array $binds, $prefId, $domainId): void
    {
        global $db_server;
        $t = TB_PREFIX . 'invoices';
        $pref = dbQuery('SELECT pref_description, pref_inv_wording, status, locale, pref_invoice_id_prefix, pref_invoice_id_format
            FROM ' . TB_PREFIX . 'preferences WHERE pref_id = :pid AND domain_id = :domain_id',
            ':pid', $prefId, ':domain_id', $domainId)->fetch(PDO::FETCH_ASSOC) ?: [];

        $format = (string) ($pref['pref_invoice_id_format'] ?? '');
        $number = $db_server === 'mysql' ? 'CAST(index_id AS CHAR)' : 'CAST(index_id AS TEXT)';
        if (preg_match('/^%0(\d{1,2})d$/', $format, $m)) {
            $n = (int) $m[1];
            $number = $db_server === 'sqlite'
                ? "printf('%0{$n}d', index_id)"
                : "CASE WHEN LENGTH($number) >= $n THEN $number ELSE LPAD($number, $n, '0') END";
        } elseif ($format !== '' && !str_contains($where, ':one')) {
            // Only PHP can apply any other format, so do these one at a time.
            foreach (dbQuery("SELECT id FROM $t WHERE $where", ...$binds)->fetchAll(PDO::FETCH_COLUMN) as $id) {
                self::refreshNames("$where AND id = :one", [...$binds, ':one', $id], $prefId, $domainId);
            }
            return;
        } elseif ($format !== '') {
            $indexId = (int) dbQuery("SELECT index_id FROM $t WHERE $where", ...$binds)->fetchColumn();
            try {
                $formatted = sprintf($format, $indexId);
            } catch (ValueError | ArgumentCountError $e) {
                $formatted = (string) $indexId;
            }
            $number = ':number';
            array_push($binds, ':number', $formatted);
        }

        $lookup = fn (string $table, string $field, string $key) =>
            '(SELECT x.' . $field . ' FROM ' . TB_PREFIX . "$table x WHERE x.id = $t.$key AND x.domain_id = $t.domain_id)";
        $concat = fn (string ...$parts) => $db_server === 'mysql' ? 'CONCAT(' . implode(', ', $parts) . ')' : implode(' || ', $parts);
        $prefix = 'COALESCE(' . $lookup('biller', 'biller_invoice_prefix', 'biller_id') . ", '')";
        // A currency without a sign or code leaves what the invoice already shows.
        $currency = fn (string $field) => "(SELECT cur.$field FROM " . TB_PREFIX . "currency cur
            WHERE cur.id = $t.currency_id AND cur.domain_id = $t.domain_id AND cur.currency_sign <> '' AND cur.currency_code <> '')";

        $indexBinds = $number === ':number' ? [':number2', end($binds)] : [];
        $number2 = $number === ':number' ? ':number2' : $number;

        dbQuery("UPDATE $t SET
                denorm_biller_name = COALESCE(" . $lookup('biller', 'name', 'biller_id') . ", ''),
                denorm_customer_name = COALESCE(" . $lookup('customers', 'name', 'customer_id') . ", ''),
                denorm_index_name = TRIM(" . $concat(':wording', "' '", $prefix, ':prefix1', $number) . "),
                denorm_index_id = TRIM(" . $concat($prefix, ':prefix2', $number2) . "),
                denorm_preference_description = :pdesc,
                denorm_preference_status = :pstat,
                denorm_currency_locale = :locale,
                currency_sign = COALESCE(" . $currency('currency_sign') . ", currency_sign),
                denorm_currency_code = COALESCE(" . $currency('currency_code') . ", denorm_currency_code)
            WHERE $where",
            ':wording', (string) ($pref['pref_inv_wording'] ?? ''),
            ':prefix1', (string) ($pref['pref_invoice_id_prefix'] ?? ''),
            ':prefix2', (string) ($pref['pref_invoice_id_prefix'] ?? ''),
            ':pdesc', (string) ($pref['pref_description'] ?? ''),
            ':pstat', (int) ($pref['status'] ?? 0),
            ':locale', (string) ($pref['locale'] ?? ''),
            ...$binds, ...$indexBinds
        );
    }

    /**
     * Copy display denorm fields from invoices onto their payments.
     */
    private static function syncPayments(string $column, $value, $domainId): void
    {
        global $db_server;
        $fields = [
            'denorm_invoice_index_name' => 'iv.denorm_index_name',
            'denorm_biller_name'        => 'iv.denorm_biller_name',
            'denorm_customer_name'      => 'iv.denorm_customer_name',
            'denorm_currency_sign'      => "COALESCE(iv.currency_sign, '')",
            'denorm_currency_code'      => "COALESCE(iv.denorm_currency_code, '')",
            'denorm_currency_locale'    => "COALESCE(iv.denorm_currency_locale, '')",
        ];
        $p = TB_PREFIX . 'payment';
        $iv = TB_PREFIX . 'invoices';
        $match = 'iv.id = p.ac_inv_id AND iv.domain_id = p.domain_id';
        $set = [];
        foreach ($fields as $field => $source) {
            $set[] = match ($db_server) {
                'mysql'  => "p.$field = $source",
                'pgsql'  => "$field = $source",
                default  => "$field = COALESCE((SELECT $source FROM $iv iv WHERE $match), '')",
            };
        }
        $set = implode(', ', $set);
        $scope = "iv.domain_id = :domain_id AND iv.$column = :value";
        $sql = match ($db_server) {
            'mysql' => "UPDATE $p p INNER JOIN $iv iv ON ($match) SET $set WHERE $scope",
            'pgsql' => "UPDATE $p p SET $set FROM $iv iv WHERE $match AND $scope",
            default => "UPDATE $p AS p SET $set WHERE p.domain_id = :domain_id2 AND p.ac_inv_id IN (SELECT iv.id FROM $iv iv WHERE $scope)",
        };
        $binds = [':domain_id', $domainId, ':value', $value];
        if ($db_server === 'sqlite') {
            array_push($binds, ':domain_id2', $domainId);
        }
        dbQuery($sql, ...$binds);
    }

    /**
     * @return array{checked:int, mismatches:int}
     */
    public static function verifyDomain($domainId = null): array
    {
        $domainId = domain_id::get($domainId);
        global $db_server;

        $sql = '
            SELECT COUNT(*) AS c FROM (
                SELECT iv.id
                FROM ' . TB_PREFIX . 'invoices iv
                LEFT JOIN (
                    SELECT invoice_id, domain_id, SUM(total) AS s
                    FROM ' . TB_PREFIX . 'invoice_items
                    GROUP BY invoice_id, domain_id
                ) ii ON (ii.invoice_id = iv.id AND ii.domain_id = iv.domain_id)
                LEFT JOIN (
                    SELECT ac_inv_id, domain_id, SUM(ac_amount) AS s
                    FROM ' . TB_PREFIX . 'payment
                    GROUP BY ac_inv_id, domain_id
                ) ap ON (ap.ac_inv_id = iv.id AND ap.domain_id = iv.domain_id)
                WHERE iv.domain_id = :domain_id
                AND (
                    ABS(COALESCE(ii.s, 0) - iv.denorm_invoice_total) > 0.000001
                    OR ABS(COALESCE(ap.s, 0) - iv.denorm_amount_paid) > 0.000001
                    OR ABS((COALESCE(ii.s, 0) - COALESCE(ap.s, 0)) - iv.denorm_amount_owing) > 0.000001
                )
            ) t';
        if ($db_server === 'pgsql') {
            $sql = '
                SELECT COUNT(*)::int AS c FROM (
                    SELECT iv.id
                    FROM ' . TB_PREFIX . 'invoices iv
                    LEFT JOIN (
                        SELECT invoice_id, domain_id, SUM(total) AS s
                        FROM ' . TB_PREFIX . 'invoice_items
                        GROUP BY invoice_id, domain_id
                    ) ii ON (ii.invoice_id = iv.id AND ii.domain_id = iv.domain_id)
                    LEFT JOIN (
                        SELECT ac_inv_id, domain_id, SUM(ac_amount) AS s
                        FROM ' . TB_PREFIX . 'payment
                        GROUP BY ac_inv_id, domain_id
                    ) ap ON (ap.ac_inv_id = iv.id AND ap.domain_id = iv.domain_id)
                    WHERE iv.domain_id = :domain_id
                    AND (
                        ABS(COALESCE(ii.s, 0) - iv.denorm_invoice_total) > 0.000001
                        OR ABS(COALESCE(ap.s, 0) - iv.denorm_amount_paid) > 0.000001
                        OR ABS((COALESCE(ii.s, 0) - COALESCE(ap.s, 0)) - iv.denorm_amount_owing) > 0.000001
                    )
                ) t';
        }

        $bad = (int) (dbQuery($sql, ':domain_id', $domainId)->fetch(PDO::FETCH_ASSOC)['c'] ?? 0);
        $sqlN = 'SELECT COUNT(*) AS n FROM ' . TB_PREFIX . 'invoices WHERE domain_id = :domain_id';
        $n = (int) (dbQuery($sqlN, ':domain_id', $domainId)->fetch(PDO::FETCH_ASSOC)['n'] ?? 0);

        return ['checked' => $n, 'mismatches' => $bad];
    }
}
