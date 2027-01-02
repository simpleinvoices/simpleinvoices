<?php
/**
 * Blade-compatible helpers for template output.
 * The blade_*() functions return HTML, so print them with {!! !!}.
 */

// --- Request / form helpers (direct $_GET / $_POST access for Blade templates) ---

/**
 * Get POST value(s).
 *
 * @param string|null $key    Key (e.g. 'name', 'submit'); null = entire $_POST
 * @param mixed       $default Default when key missing
 * @return mixed
 */
function post($key = null, $default = '') {
    if ($key === null) {
        return $_POST ?? [];
    }
    return $_POST[$key] ?? $default;
}

/**
 * Get GET value(s).
 *
 * @param string|null $key    Key; null = entire $_GET
 * @param mixed       $default Default when key missing
 * @return mixed
 */
function get($key = null, $default = '') {
    if ($key === null) {
        return $_GET ?? [];
    }
    return $_GET[$key] ?? $default;
}

/**
 * Whether the request is a POST and (optionally) a submit key is present.
 *
 * @param string|null $submitKey Name of submit button (default 'submit'); null = any POST
 * @return bool
 */
function form_submitted($submitKey = 'submit') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return false;
    }
    if ($submitKey === null) {
        return true;
    }
    return isset($_POST[$submitKey]);
}

/**
 * Merge city, state, zip onto one line with commas; optional street lines with "Address:" label.
 *
 * @param array $params field1 (city), field2 (state), field3 (zip), street1, street2, class1, class2, colspan
 * @return string HTML table row(s)
 */
function blade_merge_address(array $params) {
    global $LANG;
    $skip_section = false;
    $ma = '';
    $field1 = $params['field1'] ?? null;
    $field2 = $params['field2'] ?? null;
    $field3 = $params['field3'] ?? null;
    $street1 = $params['street1'] ?? null;
    $street2 = $params['street2'] ?? null;
    $class1 = htmlspecialchars((string)($params['class1'] ?? ''), ENT_QUOTES, 'UTF-8');
    $class2 = htmlspecialchars((string)($params['class2'] ?? ''), ENT_QUOTES, 'UTF-8');
    $colspan = htmlspecialchars((string)($params['colspan'] ?? '3'), ENT_QUOTES, 'UTF-8');

    if (($field1 != null || $field2 != null || $field3 != null) && ($street1 == null && $street2 == null)) {
        $ma .= "\n\t\t<tr>\n\t\t\t<td class='" . $class1 . "'>" . ($LANG['address'] ?? '') . ":</td>\n\t\t\t<td class='" . $class2 . "' colspan='" . $colspan . "'>";
        $skip_section = true;
    }
    if (($field1 != null || $field2 != null || $field3 != null) && !$skip_section) {
        $ma .= "\n\t\t<tr>\n\t\t\t<td class='" . $class1 . "'></td>\n\t\t\t<td class='" . $class2 . "' colspan='" . $colspan . "'>";
    }
    if ($field1 != null) {
        $ma .= htmlspecialchars((string)$field1, ENT_QUOTES, 'UTF-8');
    }
    if ($field1 != null && $field2 != null) {
        $ma .= ", ";
    }
    if ($field2 != null) {
        $ma .= htmlspecialchars((string)$field2, ENT_QUOTES, 'UTF-8');
    }
    if (($field1 != null || $field2 != null) && $field3 != null) {
        $ma .= ", ";
    }
    if ($field3 != null) {
        $ma .= htmlspecialchars((string)$field3, ENT_QUOTES, 'UTF-8');
    }
    $ma .= "</td>\n\t\t</tr>";
    return $ma;
}

/**
 * Print a single custom field label/value in a table cell (invoice itemised custom fields).
 *
 * @param array $params label, field
 * @return string HTML <td> or empty string
 */
function blade_inv_itemised_cf(array $params) {
    $field = $params['field'] ?? null;
    if ($field == null) {
        return '';
    }
    $label = $params['label'] ?? '';
    return "<td width=\"50%\">" . htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') . ": " . htmlspecialchars((string)$field, ENT_QUOTES, 'UTF-8') . "</td>";
}

/**
 * Print a table row with label and value only if value is not null.
 *
 * @param array $params label, field, class1, class2, colspan
 * @return string HTML <tr>...</tr> or empty string
 */
function blade_print_if_not_null(array $params) {
    $field = $params['field'] ?? null;
    if ($field == null) {
        return '';
    }
    $label = htmlspecialchars((string)($params['label'] ?? ''), ENT_QUOTES, 'UTF-8');
    $class1 = htmlspecialchars((string)($params['class1'] ?? ''), ENT_QUOTES, 'UTF-8');
    $class2 = htmlspecialchars((string)($params['class2'] ?? ''), ENT_QUOTES, 'UTF-8');
    $colspan = htmlspecialchars((string)($params['colspan'] ?? '3'), ENT_QUOTES, 'UTF-8');
    return "\n\t\t<tr>\n\t\t\t<td class='" . $class1 . "'>" . $label . ":</td>\n\t\t\t<td class='" . $class2 . "' colspan='" . $colspan . "'>" . htmlspecialchars((string)$field, ENT_QUOTES, 'UTF-8') . "</td>\n\t\t</tr>";
}

/**
 * Build <select> and <option>s (legacy {html_options} tag).
 *
 * @param array $params name, options (assoc value=>label), or values+output (parallel arrays), selected, and any HTML attr (e.g. class)
 * @return string HTML <select>...</select> or just <option>s if no name
 */
function blade_html_options(array $params) {
    $name = $params['name'] ?? null;
    $options = $params['options'] ?? null;
    $values = $params['values'] ?? null;
    $output = $params['output'] ?? null;
    $selected = $params['selected'] ?? null;

    if ($options !== null && is_array($options)) {
        $valueLabelPairs = [];
        foreach ($options as $val => $label) {
            $valueLabelPairs[] = [ (string)$val, (string)$label ];
        }
    } elseif ($values !== null && is_array($values) && $output !== null && is_array($output)) {
        $valueLabelPairs = [];
        $n = min(count($values), count($output));
        for ($i = 0; $i < $n; $i++) {
            $valueLabelPairs[] = [ (string)$values[$i], (string)$output[$i] ];
        }
    } elseif ($values !== null && is_array($values)) {
        $valueLabelPairs = [];
        foreach ($values as $v) {
            $valueLabelPairs[] = [ (string)$v, (string)$v ];
        }
    } else {
        return '';
    }

    $selectedStr = $selected !== null ? (string)$selected : '';
    $opts = '';
    foreach ($valueLabelPairs as list($val, $label)) {
        $valEsc = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
        $labelEsc = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        $sel = ($valEsc === $selectedStr || (string)$val === $selectedStr) ? ' selected="selected"' : '';
        $opts .= '<option value="' . $valEsc . '"' . $sel . '>' . $labelEsc . '</option>';
    }

    if ($name === null || $name === '') {
        return $opts;
    }

    $attrs = [];
    $allowed = [ 'name', 'class', 'id', 'style', 'disabled', 'readonly', 'required' ];
    foreach ($allowed as $attr) {
        if (isset($params[$attr]) && $params[$attr] !== '' && $params[$attr] !== null) {
            $attrs[$attr] = htmlspecialchars((string)$params[$attr], ENT_QUOTES, 'UTF-8');
        }
    }
    if (!isset($attrs['name'])) {
        $attrs['name'] = htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8');
    }
    $attrStr = '';
    foreach ($attrs as $k => $v) {
        $attrStr .= ' ' . $k . '="' . $v . '"';
    }
    return '<select' . $attrStr . '>' . $opts . '</select>';
}

/**
 * The "Pay with" buttons of an invoice.
 *
 * @param array $params type (comma-separated processors of the preference), invoice (id), amount (still owing)
 * @return string HTML or empty string
 */
function blade_online_payment_link(array $params): string {
    global $LANG, $siUrl;

    $url        = getURL();
    $types      = array_map('trim', explode(',', (string) ($params['type'] ?? '')));
    $invoice_id = (int) ($params['invoice'] ?? 0);

    $items = [];

    $gateways = [
        'paypal_commerce' => [
            'url_key'   => 'paypal_checkout',
            'icon'      => 'paypal',
            'label_key' => 'pay_with_paypal',
            'label_def' => 'PayPal',
        ],
        'stripe' => [
            'url_key'   => 'stripe_checkout',
            'icon'      => 'stripe',
            'label_key' => 'pay_with_stripe',
            'label_def' => 'Stripe',
        ],
        'mollie' => [
            'url_key'   => 'mollie_checkout',
            'icon'      => 'ideal',
            'label_key' => 'pay_with_mollie',
            'label_def' => 'Mollie',
        ],
        'authorizenet' => [
            'url_key'   => 'authorizenet_checkout',
            'icon'      => 'authorize',
            'label_key' => 'pay_with_authorizenet',
            'label_def' => 'Authorize.net',
        ],
        'kofi' => [
            'url_key'   => 'kofi_checkout',
            'icon'      => 'cash-app',
            'label_key' => 'pay_with_kofi',
            'label_def' => 'Ko-fi',
            'target'    => '_blank',
        ],
        'coinbase' => [
            'url_key'   => 'coinbase_checkout',
            'icon'      => 'bitcoin',
            'label_key' => 'pay_with_coinbase',
            'label_def' => 'Crypto',
        ],
        'adyen' => [
            'url_key'   => 'adyen_checkout',
            'icon'      => 'adyen',
            'label_key' => 'pay_with_adyen',
            'label_def' => 'Adyen',
        ],
        'eway_rapid' => [
            'url_key'   => 'eway_checkout',
            'icon'      => 'eway',
            'label_key' => 'pay_with_eway',
            'label_def' => 'eWay',
        ],
        'paymentsgateway_modern' => [
            'url_key'   => 'paymentsgateway_checkout',
            'icon'      => 'sage',
            'label_key' => 'pay_with_paymentsgateway',
            'label_def' => 'Pay Online',
        ],
    ];

    foreach ($gateways as $key => $gw) {
        if (!in_array($key, $types)) {
            continue;
        }
        $amount = (float) ($params['amount'] ?? 0);
        if ($key !== 'kofi' && ($invoice_id <= 0 || $amount <= 0)) {
            continue;
        }
        $href = htmlspecialchars($siUrl, ENT_QUOTES) . '/index.php?module=api&view=' . urlencode($gw['url_key']) . '&invoice_id=' . $invoice_id;
        $label = htmlspecialchars($LANG[$gw['label_key']] ?? $gw['label_def'], ENT_QUOTES, 'UTF-8');
        $target = isset($gw['target']) ? ' target="' . htmlspecialchars($gw['target'], ENT_QUOTES) . '"' : '';
        $iconUrl = htmlspecialchars($url, ENT_QUOTES) . '/templates/invoices/img/payments/' . urlencode($gw['icon']) . '.svg';
        $items[] = ['href' => $href, 'label' => $label, 'target' => $target, 'iconUrl' => $iconUrl];
    }

    if (empty($items)) {
        return '';
    }

    $cells = [];
    $n = count($items);
    foreach ($items as $i => $it) {
        $isLast = ($i === $n - 1);
        $borderRight = $isLast ? 'border-right: none;' : 'border-right: 1px solid #e2e8f0;';
        // Spans + CSS table display (not <table> inside <a>) so mPDF emits a single clickable link region.
        $inner = '<span class="si-payment-pay-pair">'
            . '<span class="si-payment-pay-icon-wrap">'
            . '<img src="' . $it['iconUrl'] . '" alt="' . $it['label'] . '" width="40" height="25" class="si-payment-pay-btn-img" />'
            . '</span>'
            . '<span class="si-payment-pay-text-col">'
            . '<span class="si-payment-pay-label">' . $it['label'] . '</span>'
            . '</span>'
            . '</span>';

        $cells[] = '<td class="si-payment-links-cell" style="vertical-align: top; text-align: left; padding: 10px 14px; '
            . $borderRight . '">'
            . '<a href="' . $it['href'] . '" class="si-payment-pay-btn"' . $it['target'] . '>'
            . $inner
            . '</a></td>';
    }

    return '<div class="si-payment-links">'
        . '<div class="si-payment-links-heading">' . htmlspecialchars($LANG['pay_with'] ?? 'Pay with', ENT_QUOTES, 'UTF-8') . '</div>'
        . '<table class="si-payment-links-table" width="100%" cellspacing="0" cellpadding="0" '
        . 'style="width: 100%; border-collapse: collapse; border: 1px solid #e2e8f0; table-layout: fixed;"><tr>'
        . implode('', $cells)
        . '</tr></table>'
        . '</div>';
}

/** The heading of a page, also used as the title of the browser tab. */
function pageTitle(string $module, string $view): string
{
    global $LANG;
    $keys = [
        'index_index'                              => 'title_view_index',
        'reports_index'                            => 'all_reports',
        'reports_report_invoice_profit'            => 'profit_per_invoice',
        'reports_report_sales_total'               => 'total_sales',
        'reports_report_sales_by_periods'          => 'monthly_sales_per_year',
        'reports_report_sales_customers_total'     => 'sales_by_customers',
        'reports_report_tax_total'                 => 'total_taxes',
        'reports_report_biller_total'              => 'biller_sales',
        'reports_report_biller_by_customer'        => 'biller_sales_by_customer_totals',
        'reports_report_products_sold_total'       => 'product_sales',
        'reports_report_products_sold_by_customer' => 'products_by_customer',
        'reports_report_debtors_by_amount'         => 'debtors_by_amount_owed',
        'reports_report_debtors_by_aging'          => 'debtors_by_aging_periods',
        'reports_report_debtors_owing_by_customer' => 'total_owed_per_customer',
        'reports_report_debtors_aging_total'       => 'total_by_aging_periods',
        'reports_database_log'                     => 'database_log',
        'invoices_manage'                          => 'manage_invoices',
        'invoices_itemised'                        => 'new_invoice_itemised',
        'invoices_total'                           => 'new_invoice_total',
        'invoices_details'                         => 'invoice',
        'invoices_add_invoice_item'                => 'add_invoice_item',
        'invoices_manage_js'                       => 'manage_invoices',
        'cron_manage'                              => 'recurrence',
        'cron_add'                                 => 'new_recurrence',
        'cron_edit'                                => 'recurrence',
        'payments_manage'                          => 'manage_payments',
        'payments_process'                         => 'process_payment',
        'payments_eway'                            => 'process_payment_via_eway',
        'customers_manage'                         => 'manage_customers',
        'customers_add'                            => 'customer_add',
        'customers_details'                        => 'customer_details',
        'billers_manage'                           => 'manage_billers',
        'billers_add'                              => 'add_new_biller',
        'billers_details'                          => 'biller_details',
        'products_manage'                          => 'manage_products',
        'products_add'                             => 'add_new_product',
        'products_details'                         => 'product_edit',
        'user_manage'                              => 'users',
        'user_details'                             => 'details',
        'inventory_manage'                         => 'inventory',
        'inventory_add'                            => 'new_inventory_movement',
        'inventory_edit'                           => 'inventory',
        'product_attribute_manage'                 => 'manage_product_attributes',
        'product_attribute_add'                    => 'add_product_attribute',
        'product_attribute_details'                => 'product_attribute',
        'product_value_manage'                     => 'manage_product_values',
        'product_value_add'                        => 'add_product_value',
        'product_value_details'                    => 'product_value',
        'system_defaults_manage'                   => 'system_preferences',
        'system_defaults_edit'                     => 'system_preferences',
        'custom_fields_manage'                     => 'manage_custom_fields',
        'custom_fields_details'                    => 'custom_field',
        'tax_rates_manage'                         => 'manage_tax_rates',
        'tax_rates_add'                            => 'add_tax_rate',
        'tax_rates_details'                        => 'tax_rate_details',
        'preferences_manage'                       => 'manage_invoice_preferences',
        'preferences_add'                          => 'add_new_preference',
        'preferences_details'                      => 'invoice_preferences',
        'payment_types_manage'                     => 'manage_payment_types',
        'payment_types_add'                        => 'add_payment_type',
        'payment_types_details'                    => 'payment_type_details',
        'payment_terms_manage'                     => 'manage_payment_terms',
        'payment_terms_add'                        => 'add_payment_term',
        'payment_terms_details'                    => 'payment_term_details',
        'payment_terms_save'                       => 'manage_payment_terms',
        'currencies_manage'                        => 'currencies',
        'currencies_add'                           => 'currencies',
        'currencies_details'                       => 'currencies',
        'currencies_save'                          => 'currencies',
        'options_database_sqlpatches' => 'apply_updates',
        'options_manage_sqlpatches' => 'applied_database_patches',
        'options_manage_cronlog' => 'cron_log',
        'auth_unlinked_account' => 'account_not_linked',
        'payment_success' => 'payments',
        'payment_cancel' => 'payments',
        'preferences_wizard_currency' => 'currency',
        'options_index'                            => 'options',
        'options_backup_database'                  => 'backup_database',
        'options_invoice_denorm'                   => 'invoice_denorm_title',
        'statement_index'                          => 'statement_of_invoices',
        'statement_email'                          => 'email_statement_as_pdf',
        'admin_index'                              => 'admin_dashboard',
        'admin_app_settings'                       => 'admin_app_appearance_menu',
        'admin_domains'                            => 'manage_domains',
        'admin_domain_add'                         => 'add_domain',
        'admin_domain_edit'                        => 'edit_domain',
        'admin_domain_admin_users'                 => 'domain_admin_users',
        'domain_admin_index'                       => 'domain_admin_dashboard',
        'domain_admin_all_users'                   => 'all_domain_users',
        'domain_admin_users'                       => 'login_accounts',
        'domain_admin_user_add'                    => 'add_login_account',
        'domain_admin_user_edit'                   => 'edit_login_account',
        'admin_domain_save'                        => 'manage_domains',
        'auth_login'                               => 'login',
        'auth_customer_login'                      => 'login',
    ];
    $key = $keys[$module . '_' . $view] ?? '';
    return $LANG[$key]
        ?? ($LANG['title_view_' . $view] ?? $LANG[$view] ?? ucfirst($view))
            . ' ' . ($LANG['title_module_' . $module] ?? $LANG[$module] ?? ucfirst($module));
}
