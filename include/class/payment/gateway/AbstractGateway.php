<?php

abstract class AbstractGateway {

    protected array $config;

    public function __construct(array $config) {
        $this->config = $config;
    }

    /**
     * Create a hosted checkout session and return the redirect URL.
     *
     * @return string URL to redirect the customer to
     */
    abstract public function createCheckoutSession(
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
    ): string;

    protected function isTestMode(): bool {
        return !empty($this->config['test_mode']);
    }

    /** How many decimals the currency has: none for yen, three for Kuwaiti dinars. */
    public static function decimals(string $currencyCode): int {
        return match (strtoupper($currencyCode)) {
            'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' => 0,
            'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' => 3,
            default => 2,
        };
    }

    /** 12.34 dollars is 1234 cents; 1200 yen is 1200. */
    public static function toMinorUnits(float $amount, string $currencyCode): int {
        return (int) round($amount * 10 ** static::decimals($currencyCode));
    }

    public static function fromMinorUnits(int $amount, string $currencyCode): float {
        return $amount / 10 ** static::decimals($currencyCode);
    }

    protected static function formatAmount(float $amount, string $currencyCode): string {
        return number_format($amount, static::decimals($currencyCode), '.', '');
    }

    /**
     * Call the processor and decode its JSON reply.
     *
     * @param array|string|null $body An array is sent as JSON; a string is sent as it is
     */
    protected function request(string $method, string $url, array|string|null $body = null, array $headers = [], string $login = ''): array {
        $headers[] = 'Accept: application/json';
        $options = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
        ];
        if (is_array($body)) {
            $headers[] = 'Content-Type: application/json';
            $body      = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        if ($login !== '') {
            $options[CURLOPT_USERPWD] = $login;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, $options + [CURLOPT_HTTPHEADER => $headers]);
        $reply = curl_exec($ch);
        if ($reply === false) {
            throw new RuntimeException(static::class . ' could not connect: ' . curl_error($ch));
        }
        // Authorize.net puts a byte order mark before the JSON.
        $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $reply), true);
        return is_array($data) ? $data : [];
    }
}
