<?php
declare(strict_types=1);

namespace HarkAngel\Payment;

use RuntimeException;
use PDO;
use PDOException;

final class MpesaClient
{
    private static array $tokenMemoryCache = [];

    public function __construct(private readonly PaymentConfig $config, private readonly ?PDO $pdo = null)
    {
    }

    public function initiate(string $phone, int $amount, string $reference): array
    {
        $timestamp = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Nairobi')))->format('YmdHis');
        $password = base64_encode($this->config->shortcode . $this->config->passkey . $timestamp);
        return $this->post('/mpesa/stkpush/v1/processrequest', [
            'BusinessShortCode' => $this->config->shortcode,
            'Password' => $password,
            'Timestamp' => $timestamp,
            'TransactionType' => $this->config->transactionType,
            'Amount' => $amount,
            'PartyA' => $phone,
            'PartyB' => $this->config->shortcode,
            'PhoneNumber' => $phone,
            'CallBackURL' => $this->config->callbackUrl,
            'AccountReference' => substr($reference, 0, 12),
            'TransactionDesc' => 'HA Tickets',
        ], true);
    }

    public function query(string $checkoutRequestId): array
    {
        $timestamp = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Nairobi')))->format('YmdHis');
        return $this->post('/mpesa/stkpushquery/v1/query', [
            'BusinessShortCode' => $this->config->shortcode,
            'Password' => base64_encode($this->config->shortcode . $this->config->passkey . $timestamp),
            'Timestamp' => $timestamp,
            'CheckoutRequestID' => $checkoutRequestId,
        ], false);
    }

    private function post(string $path, array $payload, bool $requestCanBeUnknown): array
    {
        $token = $this->accessToken();
        $handle = curl_init($this->config->baseUrl . $path);
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        if (!is_string($body)) {
            throw new ProviderTransportException('Daraja network request failed: ' . ($error ?: 'no response'), $requestCanBeUnknown);
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new ProviderTransportException('Daraja returned an invalid response.', $requestCanBeUnknown);
        }
        if ($status < 200 || $status >= 300) {
            $detail = trim((string) ($decoded['errorMessage'] ?? $decoded['ResponseDescription'] ?? ''));
            $message = 'Daraja returned HTTP ' . $status . ($detail !== '' ? ': ' . mb_substr($detail, 0, 180) : '.');
            throw new ProviderTransportException($message, $requestCanBeUnknown && ($status === 0 || $status >= 500));
        }
        return $decoded;
    }

    private function accessToken(): string
    {
        $cacheKey = $this->config->environment . ':' . hash('sha256', $this->config->consumerKey);
        $cached = self::$tokenMemoryCache[$cacheKey] ?? null;
        if (is_array($cached) && (int) $cached['expires_at'] > time() + 30) return (string) $cached['token'];

        if ($this->pdo !== null) {
            try {
                $query = $this->pdo->prepare('SELECT access_token, expires_at FROM mpesa_access_tokens WHERE environment = :environment AND expires_at > DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 30 SECOND) LIMIT 1');
                $query->execute(['environment' => $this->config->environment]);
                $row = $query->fetch();
                if ($row) {
                    self::$tokenMemoryCache[$cacheKey] = ['token' => (string) $row['access_token'], 'expires_at' => strtotime((string) $row['expires_at']) ?: 0];
                    return (string) $row['access_token'];
                }
            } catch (PDOException) {
                // Migrations can be applied after deployment; continue without a persistent token cache.
            }
        }

        $handle = curl_init($this->config->baseUrl . '/oauth/v1/generate?grant_type=client_credentials');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => $this->config->consumerKey . ':' . $this->config->consumerSecret,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        if (!is_string($body) || $status < 200 || $status >= 300) {
            throw new ProviderTransportException('Daraja authentication failed: ' . ($error ?: 'HTTP ' . $status), false);
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded) || empty($decoded['access_token'])) {
            throw new ProviderTransportException('Daraja did not return an access token.', false);
        }
        $token = (string) $decoded['access_token'];
        $expiresIn = max(120, (int) ($decoded['expires_in'] ?? 3599) - 60);
        self::$tokenMemoryCache[$cacheKey] = ['token' => $token, 'expires_at' => time() + $expiresIn];
        if ($this->pdo !== null) {
            try {
                $store = $this->pdo->prepare('INSERT INTO mpesa_access_tokens (environment, access_token, expires_at) VALUES (:environment, :token, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL :ttl SECOND)) ON DUPLICATE KEY UPDATE access_token = VALUES(access_token), expires_at = VALUES(expires_at)');
                $store->execute(['environment' => $this->config->environment, 'token' => $token, 'ttl' => $expiresIn]);
            } catch (PDOException $exception) {
                error_log('Could not persist the Daraja access token cache: ' . $exception->getMessage());
            }
        }
        return $token;
    }
}
