<?php
require __DIR__ . '/bootstrap.php';
$config = new HarkAngel\Payment\PaymentConfig();
if ($config->environment !== 'sandbox') throw new RuntimeException('Refusing to send the smoke test outside sandbox mode.');
$reference = 'SMOKE' . strtoupper(bin2hex(random_bytes(3)));
$result = (new HarkAngel\Payment\MpesaClient($config))->initiate('254799973820', 1, $reference);
echo 'MODE=sandbox' . PHP_EOL;
echo 'RESPONSE_CODE=' . (string) ($result['ResponseCode'] ?? 'missing') . PHP_EOL;
echo 'DESCRIPTION=' . (string) ($result['ResponseDescription'] ?? 'missing') . PHP_EOL;
echo 'CHECKOUT_ID=' . (empty($result['CheckoutRequestID']) ? 'missing' : 'received') . PHP_EOL;
echo 'MERCHANT_ID=' . (empty($result['MerchantRequestID']) ? 'missing' : 'received') . PHP_EOL;
