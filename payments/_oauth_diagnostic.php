<?php
require __DIR__ . '/bootstrap.php';
$config = new HarkAngel\Payment\PaymentConfig();
$curl = curl_init($config->baseUrl . '/oauth/v1/generate?grant_type=client_credentials');
curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERPWD => $config->consumerKey . ':' . $config->consumerSecret, CURLOPT_HTTPAUTH => CURLAUTH_BASIC, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20]);
$body = curl_exec($curl);
echo 'HTTP=' . (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) . PHP_EOL;
echo 'CURL_ERROR=' . (curl_error($curl) ?: 'none') . PHP_EOL;
$decoded = is_string($body) ? json_decode($body, true) : null;
if (is_array($decoded)) {
    echo 'TOKEN=' . (!empty($decoded['access_token']) ? 'received' : 'missing') . PHP_EOL;
    foreach (['error', 'error_description', 'errorMessage'] as $key) if (!empty($decoded[$key])) echo strtoupper($key) . '=' . mb_substr((string) $decoded[$key], 0, 200) . PHP_EOL;
} else echo 'BODY_START=' . substr(strip_tags((string) $body), 0, 250) . PHP_EOL;
curl_close($curl);
