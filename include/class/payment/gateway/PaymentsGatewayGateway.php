<?php

/**
 * Forte Checkout v2. Forte was PaymentsGateway.com, hence the name of the class.
 * https://developers.forte.net/forte-checkout-v2-auth/
 */
class PaymentsGatewayGateway extends AbstractGateway {

    public function scriptUrl(): string {
        return $this->isTestMode() ? 'https://sandbox.forte.net/checkout/v2/js' : 'https://checkout.forte.net/v2/js';
    }

    /** The payment page is opened by a signed button, so our own page with that button is the checkout. */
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
        return $successUrl;
    }

    /**
     * The attributes of the pay button. They are good for ten minutes.
     *
     * @return array<string, string>
     */
    public function buttonAttributes(int $invoiceId, string $invoiceRef, float $amount, array $customer): array {
        $button = [
            'api_access_id'  => $this->config['api_id'],
            'method'         => 'sale',
            'version_number' => '2.0',
            'total_amount'   => number_format($amount, 2, '.', ''),
            // Forte counts time in ten-millionths of a second since the year 1.
            'utc_time'       => (string) ((time() + 62135596800) * 10000000),
            'order_number'   => $invoiceRef . '-' . $invoiceId,
        ];
        // The last two are the saved customer and card, which are not used.
        $button['signature'] = hash_hmac('sha256', implode('|', $button) . '||', $this->config['secure_key']);

        return $button + array_filter([
            'hash_method'          => 'sha256',
            'location_id'          => preg_replace('/\D/', '', $this->config['location_id']),
            'billing_name'         => mb_substr($customer['attention'] ?? '', 0, 50),
            'billing_company_name' => mb_substr($customer['name'] ?? '', 0, 50),
            'billing_street_line1' => mb_substr($customer['street_address'] ?? '', 0, 35),
            'billing_street_line2' => mb_substr($customer['street_address2'] ?? '', 0, 35),
            'billing_locality'     => mb_substr($customer['city'] ?? '', 0, 25),
            'billing_region'       => mb_substr($customer['state'] ?? '', 0, 10),
            'billing_postal_code'  => mb_substr($customer['zip_code'] ?? '', 0, 15),
            'billing_phone_number' => mb_substr($customer['phone'] ?? '', 0, 15),
            'billing_email_address' => mb_substr($customer['email'] ?? '', 0, 50),
        ]);
    }

    /** @param string $url The webhook's address, exactly as it was entered at Forte */
    public function verifyWebhookSignature(string $url, string $body, string $utcTime, string $signature): bool {
        $key = $this->config['webhook_key'] ?? '';
        if (!$key) {
            return false; // without a key nothing can be verified
        }
        return hash_equals(hash_hmac('sha256', $url . '|' . $body . '|' . $utcTime, $key), strtolower($signature));
    }
}
