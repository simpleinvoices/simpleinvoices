<?php

class PayPalGateway extends AbstractGateway {

    private ?string $cachedToken = null;

    /** PayPal takes no decimals for these two either. */
    public static function decimals(string $currencyCode): int {
        return in_array(strtoupper($currencyCode), ['HUF', 'TWD'], true) ? 0 : parent::decimals($currencyCode);
    }

    private function apiBase(): string {
        return $this->isTestMode()
            ? 'https://api-m.sandbox.paypal.com'
            : 'https://api-m.paypal.com';
    }

    private function getAccessToken(): string {
        if ($this->cachedToken !== null) {
            return $this->cachedToken;
        }
        $data = $this->request('POST', $this->apiBase() . '/v1/oauth2/token', 'grant_type=client_credentials', [],
            $this->config['client_id'] . ':' . $this->config['client_secret']);
        if (empty($data['access_token'])) {
            throw new RuntimeException('PayPal OAuth failed: ' . json_encode($data));
        }
        $this->cachedToken = $data['access_token'];
        return $this->cachedToken;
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
        $result = $this->call('POST', '/v2/checkout/orders', [
            'intent'         => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => (string) $invoiceId,
                'description'  => $description ?: 'Invoice ' . $invoiceRef,
                'custom_id'    => "domain_id:{$domainId};biller_id:{$billerId};invoice_id:{$invoiceId}",
                'amount'       => [
                    'currency_code' => strtoupper($currencyCode),
                    'value'         => self::formatAmount($amount, $currencyCode),
                ],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'return_url'  => $successUrl,
                'cancel_url'  => $cancelUrl,
                'user_action' => 'PAY_NOW',
            ]]],
        ]);

        foreach ($result['links'] ?? [] as $link) {
            if (in_array($link['rel'] ?? '', ['payer-action', 'approve'], true)) {
                return $link['href'];
            }
        }
        throw new RuntimeException('PayPal order creation failed: ' . json_encode($result));
    }

    private function call(string $method, string $path, array|string|null $body = null): array {
        return $this->request($method, $this->apiBase() . $path, $body, [
            'Authorization: Bearer ' . $this->getAccessToken(),
            'Content-Type: application/json',
        ]);
    }

    public function captureOrder(string $orderId): array {
        return $this->call('POST', '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', '{}');
    }

    /** Look a payment up at PayPal, so a webhook's own claims are never trusted. */
    public function getCapture(string $captureId): array {
        return $this->call('GET', '/v2/payments/captures/' . rawurlencode($captureId));
    }
}
