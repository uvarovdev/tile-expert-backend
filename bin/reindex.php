<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
App\Database::connect()->exec('INSERT IGNORE INTO search_outbox (order_id) SELECT id FROM orders');
