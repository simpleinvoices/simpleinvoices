<?php

/**
 * Coinbase Business Checkouts API, which replaced Coinbase Commerce.
 * https://docs.cdp.coinbase.com/coinbase-business/checkout-apis/overview
 */
class CoinbaseGateway extends AbstractGateway {

    private const HOST = 'business.coinbase.com';

    private function path(): string {
        return ($this->isTestMode() ? '/sandbox' : '') . '/api/v1/checkouts';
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
            'amount'      => number_format($amount, 2, '.', ''),
            'currency'    => strtoupper($currencyCode), // converted to USDC by Coinbase
            'description' => $description ?: 'Invoice ' . $invoiceRef,
            'metadata'    => [
                'invoice_id' => (string) $invoiceId,
                'domain_id'  => (string) $domainId,
                'biller_id'  => (string) $billerId,
                'amount'     => number_format($amount, 2, '.', ''), // the notice may only give it in USDC
            ],
        ];
        // Coinbase refuses return addresses that are not https.
        if (str_starts_with($successUrl, 'https://')) {
            $body += ['successRedirectUrl' => $successUrl, 'failRedirectUrl' => $cancelUrl];
        }

        $result = $this->request('POST', 'https://' . self::HOST . $this->path(), $body, [
            'Authorization: Bearer ' . $this->token('POST', $this->path()),
        ]);
        if (empty($result['url'])) {
            throw new RuntimeException('Coinbase checkout failed: ' . json_encode($result));
        }
        return $result['url'];
    }

    /** A signed token that is good for one request and two minutes. */
    private function token(string $method, string $path): string {
        $keyId  = $this->config['api_key'];
        $secret = trim($this->config['api_secret']);
        // ECDSA keys have several lines. They arrive with a written \n in them, or with the line breaks lost by the form.
        $isPem  = (bool) preg_match('/^(-----BEGIN [A-Z ]+-----)(.+)(-----END [A-Z ]+-----)/s', $secret, $pem);
        $encode = fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $now    = time();
        $message = $encode(json_encode(['alg' => $isPem ? 'ES256' : 'EdDSA', 'typ' => 'JWT', 'kid' => $keyId, 'nonce' => bin2hex(random_bytes(16))]))
            . '.' . $encode(json_encode(['sub' => $keyId, 'iss' => 'cdp', 'aud' => ['cdp_service'], 'nbf' => $now, 'exp' => $now + 120,
                'uri' => $method . ' ' . self::HOST . $path], JSON_UNESCAPED_SLASHES));

        if ($isPem) {
            $key = openssl_pkey_get_private($pem[1] . "\n" . chunk_split(str_replace(['\n', "\r", "\n"], '', $pem[2]), 64, "\n") . $pem[3]);
            if (!$key || !openssl_sign($message, $der, $key, OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Coinbase API key secret is not valid');
            }
            return $message . '.' . $encode(self::derToRaw($der));
        }
        $key = base64_decode($secret, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('Coinbase API key secret is not valid');
        }
        return $message . '.' . $encode(sodium_crypto_sign_detached($message, $key));
    }

    /** OpenSSL wraps the two halves of the signature in DER; tokens hold them as 32 bytes each. */
    private static function derToRaw(string $der): string {
        $raw = '';
        for ($i = 0, $at = 2; $i < 2; $i++) {
            $length = ord($der[$at + 1]);
            $raw   .= str_pad(ltrim(substr($der, $at + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $at    += 2 + $length;
        }
        return $raw;
    }

    /**
     * @param string                $signature The X-Webhook-Signature header: t=time,h=header names,v1=signature
     * @param array<string, string> $headers   The request's headers, with lower-case names
     */
    public function verifyWebhookSignature(string $body, string $signature, array $headers): bool {
        $secret = $this->config['webhook_secret'] ?? '';
        if (!$secret || !preg_match('/^t=(\d+),h=([^,]*),v1=([0-9a-f]{64})$/', $signature, $m)) {
            return false; // without a key nothing can be verified
        }
        [, $time, $names, $given] = $m;
        $values = array_map(fn (string $name): string => $headers[strtolower($name)] ?? '', explode(' ', $names));
        $signed = implode('.', [$time, $names, implode('.', $values), $body]);
        return hash_equals(hash_hmac('sha256', $signed, $secret), $given) && abs(time() - (int) $time) <= 300;
    }
}
