<?php

class EwayGateway extends AbstractGateway {

    private function apiBase(): string {
        return $this->isTestMode()
            ? 'https://api.sandbox.ewaypayments.com'
            : 'https://api.ewaypayments.com';
    }

    private function login(): string {
        return $this->config['api_key'] . ':' . $this->config['api_password'];
    }

    public function createCheckoutSession(
        int    $invoiceId,
        string $invoiceRef,
        float  $amount,
        string $currencyCode,
        string $successUrl,
        string $cancelUrl,
        string $webhookUrl,
        int    $domainId,
        int    $billerId,
        string $description = ''
    ): string {
        $body = [
            'Payment' => [
                'TotalAmount'        => self::toMinorUnits($amount, $currencyCode),
                'InvoiceNumber'      => substr($invoiceRef, 0, 64),
                'InvoiceDescription' => substr($description ?: 'Invoice ' . $invoiceRef, 0, 64),
                'CurrencyCode'       => strtoupper($currencyCode),
            ],
            'RedirectUrl'     => $successUrl,
            'CancelUrl'       => $cancelUrl,
            'Method'          => 'ProcessPayment',
            'TransactionType' => 'Purchase',
            'Options'         => [
                ['Value' => 'domain_id:' . $domainId . ';invoice_id:' . $invoiceId . ';biller_id:' . $billerId],
            ],
        ];

        $result = $this->request('POST', $this->apiBase() . '/AccessCodesShared', $body, [], $this->login());

        if (empty($result['SharedPaymentUrl'])) {
            throw new RuntimeException('eWay AccessCode request failed: ' . json_encode($result));
        }
        return $result['SharedPaymentUrl'];
    }

    /**
     * Verify a completed access code and return the transaction details.
     */
    public function verifyAccessCode(string $accessCode): array {
        return $this->request('GET', $this->apiBase() . '/AccessCode/' . rawurlencode($accessCode), null, [], $this->login());
    }
}
