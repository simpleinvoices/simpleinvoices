<?php

/* Forte Checkout: a page with the signed button that opens Forte's payment window. */

require_once __DIR__ . '/_payment_gateway_helpers.php';
require_once __DIR__ . '/../../include/class/payment/gateway/AbstractGateway.php';
require_once __DIR__ . '/../../include/class/payment/gateway/PaymentsGatewayGateway.php';

$invoice_id = (int) ($_GET['invoice_id'] ?? 0);
$inv        = gatewayValidateInvoice($invoice_id, $siUrl);
$biller     = getBiller($inv['biller_id'], $inv['domain_id']);

if (empty($biller['paymentsgateway_api_id']) || empty($biller['paymentsgateway_secure_key']) || empty($biller['paymentsgateway_location_id'])) {
    header('Location: ' . $siUrl . '/index.php?module=invoices&view=manage&payment_error=config');
    exit;
}

$gateway = new PaymentsGatewayGateway([
    'api_id'      => $biller['paymentsgateway_api_id'],
    'secure_key'  => $biller['paymentsgateway_secure_key'],
    'location_id' => $biller['paymentsgateway_location_id'],
    'test_mode'   => !empty($biller['paymentsgateway_test_mode']),
]);
$customer = (new customer())->select((int) $inv['customer_id']) ?: [];
$button   = $gateway->buttonAttributes($invoice_id, (string) $inv['index_id'], (float) $inv['owing'], $customer);

$e          = fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$result_url = $siUrl . '/index.php?module=payment&gateway=paymentsgateway&invoice_id=' . $invoice_id . '&view=';
$pref       = getPreference($inv['preference_id'], $inv['domain_id']);
$currency   = $inv['currency_code'] ?? $pref['currency_code'] ?? '';
$attributes = '';
foreach ($button as $name => $value) {
    $attributes .= ' ' . $name . '="' . $e($value) . '"';
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($LANG['pay_with_paymentsgateway'] ?? 'Pay Online') ?></title>
    <link rel="stylesheet" href="<?= $e($siUrl) ?>/templates/default/vendor/tabler-core/tabler.min.css">
    <script src="<?= $e($gateway->scriptUrl()) ?>"></script>
    <script>
        // Forte tells this page how it went; the payment itself is recorded by the signed notice to the server.
        function forteResult(e) {
            var result = JSON.parse(e.data);
            if (result.event === 'success') {
                window.location = <?= json_encode($result_url . 'success') ?>;
            } else if (result.event === 'abort') {
                window.location = <?= json_encode($result_url . 'cancel') ?>;
            }
        }
    </script>
</head>
<body class="d-flex flex-column">
    <div class="container container-tight py-6 text-center">
        <h1><?= $e($biller['name']) ?></h1>
        <p class="text-secondary"><?= $e(($pref['pref_inv_wording'] ?? '') . ' ' . $inv['index_id']) ?></p>
        <p class="h2"><?= $e(siLocal::number($inv['owing']) . ' ' . $currency) ?></p>
        <button class="btn btn-primary btn-lg" callback="forteResult"<?= $attributes ?>><?= $e($LANG['pay_with_paymentsgateway'] ?? 'Pay Online') ?></button>
    </div>
</body>
</html>
<?php
exit;
