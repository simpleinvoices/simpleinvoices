<?php

$logger->log('ACH/PaymentsGateway return called', LegacyLogger::INFO);

if (($_POST['pg_response_code'] ?? '') !== 'A01') {
    $logger->log('ACH validate failed', LegacyLogger::INFO);
    echo 'PaymentsGateway.com payment validation failed.';
    return;
}

// This return message arrives through the payer's browser with nothing to prove it is
// genuine, so it is logged for a person to check and never recorded as a payment.
$logger->log('ACH return, not verified: ' . json_encode([
    'invoice_id'  => (int) ($_POST['pg_consumerorderid'] ?? $_GET['invoice_id'] ?? 0),
    'amount'      => (string) ($_POST['pg_total_amount'] ?? ''),
    'transaction' => (string) ($_POST['pg_transaction_id'] ?? ''),
]), LegacyLogger::INFO);

echo 'Thank you. Your payment will show on the invoice once it has been confirmed.';
