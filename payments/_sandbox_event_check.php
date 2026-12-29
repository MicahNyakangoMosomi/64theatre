<?php
require __DIR__ . '/bootstrap.php';
$rows = $pdo->query("SELECT e.slug,e.title,t.ticket_key,t.name,t.price,t.quantity_total,t.quantity_sold,t.quantity_reserved,e.ticket_sales_start_at,e.ticket_sales_end_at FROM events e JOIN event_tickets t ON t.event_id=e.id WHERE e.status='active' AND e.ends_at>=CURRENT_TIMESTAMP ORDER BY e.starts_at,t.id")->fetchAll();
foreach ($rows as $row) echo json_encode($row, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
