<?php

class AdyenGateway extends AbstractGateway {

    private function apiBase(): string {
        if ($this->isTestMode()) {
            return 'https://checkout-test.adyen.com/v72';
        }
        $prefix = $this->config['live_prefix'] ?? '';
        if (!$prefix) {
            throw new RuntimeException('adyen_live_prefix must be set for live mode');
        }
        return 'https://' . $prefix . '-checkout-live.adyenpayments.com/v72';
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
        // Encode routing info in merchantReference so webhooks can look up the invoice
        $body = [
            'merchantAccount' => $this->config['merchant_account'],
            'reference'       => $domainId . '|' . $billerId . '|' . $invoiceRef . '-' . $invoiceId,
            'amount'          => [
                'value'    => self::toMinorUnits($amount, $currencyCode),
                'currency' => strtoupper($currencyCode),
            ],
            'description'     => $description ?: 'Invoice ' . $invoiceRef,
            'returnUrl'       => $successUrl,
        ];

        $result = $this->request('POST', $this->apiBase() . '/paymentLinks', $body, ['X-API-Key: ' . $this->config['api_key']]);

        if (empty($result['url'])) {
            throw new RuntimeException('Adyen paymentLinks failed: ' . json_encode($result));
        }
        return $result['url'];
    }

    public function verifyWebhookHmac(array $item, string $hmacSignature): bool {
        $hmacKey = $this->config['hmac_key'] ?? '';
        if (!$hmacKey) {
            return false; // without a key nothing can be verified
        }
        $fields = [
            $item['pspReference'] ?? '',
            $item['originalReference'] ?? '',
            $item['merchantAccountCode'] ?? '',
            $item['merchantReference'] ?? '',
            (string) ($item['amount']['value'] ?? ''),
            $item['amount']['currency'] ?? '',
            $item['eventCode'] ?? '',
            $item['success'] ?? '',
        ];
        $expected = base64_encode(hash_hmac('sha256', implode(':', $fields), hex2bin($hmacKey), true));
        return hash_equals($expected, $hmacSignature);
    }
}
