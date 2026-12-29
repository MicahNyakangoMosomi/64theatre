<?php
require __DIR__ . '/../config/database.php';
$pdo->exec(file_get_contents(__DIR__ . '/migrations/005_mpesa_access_token_cache.sql'));
echo "Daraja token cache migration applied.\n";
