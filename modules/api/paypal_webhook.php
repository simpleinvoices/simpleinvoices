<?php

require_once __DIR__ . '/_payment_gateway_helpers.php';
require_once __DIR__ . '/../../include/class/payment/gateway/AbstractGateway.php';
require_once __DIR__ . '/../../include/class/payment/gateway/PayPalGateway.php';

$biller_id = (int) ($_GET['biller_id'] ?? 0);
$domain_id = (int) ($_GET['domain_id'] ?? 0);
$payload   = file_get_contents('php://input');

if ($biller_id <= 0 || $domain_id <= 0 || !$payload) {
    http_response_code(400);
    exit;
}

$biller = getBiller($biller_id, $domain_id);
if (!$biller || empty($biller['paypal_client_id'])) {
    http_response_code(400);
    exit;
}

$event = json_decode($payload, true);
if (!$event) {
    http_response_code(400);
    exit;
}

$logger->log('PayPal webhook event: ' . ($event['event_type'] ?? 'unknown'), LegacyLogger::INFO);

if (($event['event_type'] ?? '') === 'PAYMENT.CAPTURE.COMPLETED') {
    $capture_id = (string) ($event['resource']['id'] ?? '');
    $resource   = [];
    try {
        $gateway  = new PayPalGateway([
            'client_id'     => $biller['paypal_client_id'],
            'client_secret' => $biller['paypal_client_secret'],
            'test_mode'     => !empty($biller['paypal_test_mode']),
        ]);
        $resource = $capture_id !== '' ? $gateway->getCapture($capture_id) : [];
    } catch (Exception $e) {
        $logger->log('PayPal webhook lookup error: ' . $e->getMessage(), LegacyLogger::ERROR);
    }
    if (($resource['id'] ?? '') !== $capture_id || ($resource['status'] ?? '') !== 'COMPLETED') {
        $logger->log('PayPal webhook: capture not confirmed by PayPal', LegacyLogger::ERROR);
        http_response_code(400);
        exit;
    }

    $amount     = (float) ($resource['amount']['value'] ?? 0);
    $invoice_id = preg_match('/invoice_id:(\d+)/', $resource['custom_id'] ?? '', $m) ? (int) $m[1] : 0;

    if ($invoice_id > 0 && $capture_id) {
        gatewayRecordPayment(
            $invoice_id,
            $amount,
            'PayPal Capture: ' . $capture_id,
            $capture_id,
            $domain_id,
            'PayPal'
        );
    }
}

http_response_code(200);
echo 'OK';
