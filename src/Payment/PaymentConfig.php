<?php
declare(strict_types=1);

namespace HarkAngel\Payment;

use RuntimeException;

final class PaymentConfig
{
    public readonly string $environment;
    public readonly string $baseUrl;
    public readonly string $consumerKey;
    public readonly string $consumerSecret;
    public readonly string $shortcode;
    public readonly string $passkey;
    public readonly string $transactionType;
    public readonly string $callbackUrl;
    public readonly string $appKey;

    public function __construct()
    {
        $appEnvironment = strtolower(hark_setting('APP_ENV', 'development'));
        $mode = strtolower(hark_setting('MPESA_ENV', 'sandbox'));
        if (!in_array($mode, ['sandbox', 'production'], true)) {
            throw new RuntimeException('MPESA_ENV must be sandbox or production.');
        }
        if (($appEnvironment === 'production' && $mode !== 'production') || ($appEnvironment !== 'production' && $mode !== 'sandbox')) {
            throw new RuntimeException('APP_ENV and MPESA_ENV do not match. Development must use sandbox; production must use production.');
        }
        $this->environment = $mode;
        $prefix = 'MPESA_' . strtoupper($mode) . '_';
        $this->consumerKey = hark_setting($prefix . 'CONSUMER_KEY');
        $this->consumerSecret = hark_setting($prefix . 'CONSUMER_SECRET');
        $this->shortcode = hark_setting($prefix . 'SHORTCODE', $mode === 'sandbox' ? '174379' : '');
        $this->passkey = hark_setting($prefix . 'PASSKEY');
        $this->transactionType = hark_setting($prefix . 'TRANSACTION_TYPE', 'CustomerPayBillOnline');
        $this->callbackUrl = rtrim(hark_setting($prefix . 'CALLBACK_URL'), '/');
        $this->baseUrl = $mode === 'sandbox' ? 'https://sandbox.safaricom.co.ke' : 'https://api.safaricom.co.ke';
        $this->appKey = hark_setting('HARK_APP_KEY');
        foreach (['consumerKey' => $this->consumerKey, 'consumerSecret' => $this->consumerSecret, 'shortcode' => $this->shortcode, 'passkey' => $this->passkey, 'callbackUrl' => $this->callbackUrl] as $name => $value) {
            if ($value === '') throw new RuntimeException('Payment configuration is incomplete: ' . $name . '.');
        }
        if (strlen($this->appKey) < 64 || str_starts_with($this->appKey, 'replace_')) throw new RuntimeException('HARK_APP_KEY must be a securely generated value of at least 64 characters.');
        if (!str_starts_with($this->callbackUrl, 'https://')) {
            throw new RuntimeException('The M-Pesa callback URL must be public HTTPS (use your ngrok HTTPS URL in sandbox).');
        }
        if (stripos($this->callbackUrl, 'YOUR-') !== false || !str_ends_with(parse_url($this->callbackUrl, PHP_URL_PATH) ?: '', '/payments/mpesa-callback.php')) {
            throw new RuntimeException('Set the complete public M-Pesa callback URL ending in /payments/mpesa-callback.php.');
        }
        if ($mode === 'production' && (stripos($this->callbackUrl, 'ngrok') !== false || in_array(parse_url($this->callbackUrl, PHP_URL_HOST), ['localhost', '127.0.0.1'], true))) {
            throw new RuntimeException('Production M-Pesa callbacks must use the permanent live HTTPS domain.');
        }
    }
}
