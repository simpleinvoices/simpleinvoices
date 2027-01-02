<?php

require_once __DIR__ . '/_payment_gateway_helpers.php';
require_once __DIR__ . '/../../include/class/payment/gateway/AbstractGateway.php';
require_once __DIR__ . '/../../include/class/payment/gateway/CoinbaseGateway.php';

$biller_id = (int) ($_GET['biller_id'] ?? 0);
$domain_id = (int) ($_GET['domain_id'] ?? 0);
$payload   = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '';

if (!$payload) {
    http_response_code(200);
    exit('OK');
}

$event = json_decode($payload, true);
if (!$event) {
    http_response_code(400);
    exit;
}

$logger->log('Coinbase webhook event: ' . ($event['eventType'] ?? 'unknown'), LegacyLogger::INFO);

$biller = $biller_id > 0 && $domain_id > 0 ? getBiller($biller_id, $domain_id) : false;
if (!$biller || empty($biller['coinbase_webhook_secret'])) {
    $logger->log('Coinbase webhook refused: no signing key for this biller', LegacyLogger::ERROR);
    http_response_code(401);
    exit;
}
$gw = new CoinbaseGateway(['webhook_secret' => $biller['coinbase_webhook_secret']]);
if (!$gw->verifyWebhookSignature($payload, $signature, array_change_key_case(getallheaders()))) {
    $logger->log('Coinbase webhook signature invalid', LegacyLogger::ERROR);
    http_response_code(401);
    exit;
}

if (($event['eventType'] ?? '') === 'checkout.payment.success') {
    $meta        = $event['metadata'] ?? [];
    $invoice_id  = (int) ($meta['invoice_id'] ?? 0);
    $checkout_id = (string) ($event['id'] ?? '');

    if ($invoice_id > 0 && $checkout_id !== '') {
        gatewayRecordPayment(
            $invoice_id,
            (float) ($meta['amount'] ?? $event['fiatAmount'] ?? $event['amount'] ?? 0),
            'Coinbase Checkout: ' . $checkout_id,
            $checkout_id,
            $domain_id, // the signature only covers this biller's organisation
            'Coinbase'
        );
    } else {
        $logger->log('Coinbase webhook: no invoice in the notice', LegacyLogger::ERROR);
    }
}

http_response_code(200);
echo 'OK';
