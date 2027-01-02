<?php

/* Payment notices from Forte (formerly PaymentsGateway). */

require_once __DIR__ . '/_payment_gateway_helpers.php';
require_once __DIR__ . '/../../include/class/payment/gateway/AbstractGateway.php';
require_once __DIR__ . '/../../include/class/payment/gateway/PaymentsGatewayGateway.php';

$biller_id = (int) ($_GET['biller_id'] ?? 0);
$domain_id = (int) ($_GET['domain_id'] ?? 0);
$payload   = (string) file_get_contents('php://input');

$biller  = $biller_id > 0 && $domain_id > 0 ? getBiller($biller_id, $domain_id) : false;
$gateway = new PaymentsGatewayGateway(['webhook_key' => $biller['paymentsgateway_webhook_key'] ?? '']);
$genuine = $gateway->verifyWebhookSignature(
    (si_request_is_https() ? 'https://' : 'http://') . si_request_public_http_host() . ($_SERVER['REQUEST_URI'] ?? ''), // the address Forte signed
    $payload,
    $_SERVER['HTTP_X_FORTE_UTC_TIME'] ?? '',
    $_SERVER['HTTP_X_FORTE_SIGNATURE'] ?? ''
);
if (!$genuine) {
    $logger->log('Forte webhook refused: signature missing or invalid, or no webhook key for this biller', LegacyLogger::ERROR);
    http_response_code(401);
    exit;
}

$event       = json_decode($payload, true) ?: [];
$transaction = $event['transaction'] ?? [];
$logger->log('Forte webhook event: ' . ($event['type'] ?? 'unknown'), LegacyLogger::INFO);

$is_test     = ($event['environment'] ?? 'live') !== 'live';
if ($is_test === !empty($biller['paymentsgateway_test_mode'])
    && ($event['type'] ?? '') === 'transaction.sale' && ($transaction['response']['response_code'] ?? '') === 'A01') {
    $transaction_id = (string) ($transaction['transaction_id'] ?? '');
    $invoice_id     = gatewayFindInvoice((string) ($transaction['order_number'] ?? ''), $biller_id, $domain_id);

    if ($transaction_id === '' || $invoice_id <= 0) {
        $logger->log('Forte webhook: cannot find invoice for order ' . ($transaction['order_number'] ?? ''), LegacyLogger::ERROR);
    } else {
        // The customer may also have paid Forte's own fee, which is not part of the invoice.
        $amount = $transaction['subtotal_amount'] ?? $transaction['authorization_amount'] ?? 0;
        gatewayRecordPayment($invoice_id, (float) $amount, 'Forte Transaction: ' . $transaction_id, $transaction_id, $domain_id, 'Forte');
    }
}

http_response_code(200);
echo 'OK';
