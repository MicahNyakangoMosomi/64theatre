<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/admin/config/env.php';
require_once dirname(__DIR__) . '/admin/config/database.php';

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    throw new RuntimeException('PHP dependencies are missing. Run composer install in the project folder.');
}
require_once $autoload;

use HarkAngel\Payment\MpesaClient;
use HarkAngel\Payment\PaymentConfig;
use HarkAngel\Payment\PurchaseService;
use HarkAngel\Payment\TicketMailer;

function payment_services(): array
{
    global $pdo;
    static $services = null;
    if ($services === null) {
        $config = new PaymentConfig();
        $services = [
            'config' => $config,
            'purchases' => new PurchaseService($pdo, $config, new MpesaClient($config, $pdo)),
            'mailer' => new TicketMailer($pdo),
        ];
    }
    return $services;
}

function payment_json(array $body, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
