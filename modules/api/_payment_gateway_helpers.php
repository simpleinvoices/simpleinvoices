<?php

/**
 * Shared helpers for payment gateway checkout and webhook modules.
 */

// The autoloader looks for class files by name, and this one is named differently.
require_once __DIR__ . '/../../include/class/payment/type.php';

/**
 * Validate a checkout request: invoice exists, is published, and has an outstanding balance.
 * Redirects and exits on failure.
 *
 * @return array Validated invoice array
 */
function gatewayValidateInvoice(int $invoiceId, string $siUrl): array {
    if ($invoiceId <= 0) {
        header('Location: ' . $siUrl . '/index.php?module=invoices&view=manage&payment_error=invalid');
        exit;
    }

    $invoiceObj = new invoice();
    $inv = $invoiceObj->select($invoiceId);

    if (!$inv || (float) ($inv['owing'] ?? 0) <= 0 || (int) ($inv['status'] ?? 0) !== 1) {
        header('Location: ' . $siUrl . '/index.php?module=invoices&view=manage&payment_error=invalid');
        exit;
    }

    si_check_invoice_access($inv);

    return $inv;
}

/**
 * Find the invoice a processor's reference belongs to. References end in "-{invoice id}".
 * Older ones hold only the invoice number, which two invoices can share, so those
 * must match exactly one invoice of this biller.
 */
function gatewayFindInvoice(string $reference, int $billerId, int $domainId): int {
    $byId = (bool) preg_match('/^\d+-(\d+)$/', $reference, $m);
    $rows = dbQuery(
        'SELECT id FROM ' . TB_PREFIX . 'invoices WHERE ' . ($byId ? 'id' : 'index_id') . ' = :ref
            AND biller_id = :biller_id AND domain_id = :domain_id',
        ':ref', (int) ($byId ? $m[1] : $reference), ':biller_id', $billerId, ':domain_id', $domainId
    )->fetchAll(PDO::FETCH_COLUMN);
    return count($rows) === 1 ? (int) $rows[0] : 0;
}

/**
 * Record an online payment and notify the biller by email.
 * Silently skips if the payment has already been recorded (idempotent).
 */
function gatewayRecordPayment(
    int    $invoiceId,
    float  $amount,
    string $notes,
    string $onlinePaymentId,
    int    $domainId,
    string $paymentTypeName
): void {
    global $logger;

    if ($amount <= 0 || !getInvoice($invoiceId, $domainId)) {
        $logger->log($paymentTypeName . ' payment refused: invoice=' . $invoiceId . ' domain=' . $domainId, LegacyLogger::ERROR);
        return;
    }

    // Processors can send the same notice twice at once, so check and save one at a time.
    $lock = fopen('./tmp/cache/payment.lock', 'c');
    flock($lock, LOCK_EX);

    $check = new payment();
    $check->filter = 'online_payment_id';
    $check->online_payment_id = $onlinePaymentId;
    $check->domain_id = $domainId;
    if ($check->count() > 0) {
        return;
    }

    $pt = new payment_type();
    $pt->type = $paymentTypeName;
    $pt->domain_id = $domainId;

    $pay = new payment();
    $pay->ac_inv_id         = $invoiceId;
    $pay->ac_amount         = $amount;
    $pay->ac_notes          = $notes;
    $pay->ac_date           = date('Y-m-d');
    $pay->online_payment_id = $onlinePaymentId;
    $pay->domain_id         = $domainId;
    $pay->ac_payment_type   = $pt->select_or_insert_where();
    if (!$pay->insert()) {
        $logger->log($paymentTypeName . ' payment could not be saved: invoice=' . $invoiceId . ' id=' . $onlinePaymentId, LegacyLogger::ERROR);
        http_response_code(500); // the processor will send the notice again
        exit;
    }
    fclose($lock);
    dashboard_cache_clear($domainId);

    $logger->log($paymentTypeName . ' payment recorded: invoice=' . $invoiceId . ' id=' . $onlinePaymentId, LegacyLogger::INFO);

    // Notify biller
    try {
        $invoiceObj = new invoice();
        $invoice    = $invoiceObj->select($invoiceId, $domainId);
        if ($invoice) {
            $biller = getBiller($invoice['biller_id'], $domainId);
            if ($biller && !empty($biller['email'])) {
                $email = new email();
                $email->to      = $biller['email'];
                $email->from    = 'simpleinvoices@localhost.localdomain';
                $email->subject = $paymentTypeName . ' Payment Received - Invoice #' . ($invoice['index_id'] ?? $invoiceId);
                $email->notes   = "A {$paymentTypeName} payment was recorded in Simple Invoices.\n\n"
                    . "Invoice: " . ($invoice['index_id'] ?? $invoiceId) . "\n"
                    . "Amount: " . number_format($amount, 2) . "\n"
                    . "Reference: " . $onlinePaymentId . "\n"
                    . "Date: " . date('Y-m-d');
                $email->send();
            }
        }
    } catch (Exception $e) {
        $logger->log('Payment email notification failed: ' . $e->getMessage(), LegacyLogger::ERROR);
    }
}
