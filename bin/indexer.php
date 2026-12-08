<?php
declare(strict_types=1);
use App\{Database, SearchService};
require dirname(__DIR__) . '/src/bootstrap.php';
$search = new SearchService();
// One worker per deployment; REPLACE makes replay after a crash safe.
while (true) {
    try {
        $db = Database::connect();
        $search->initialize();
        do {
            $rows = $db->query('SELECT o.id,o.name,o.description,o.number,o.create_date FROM search_outbox q JOIN orders o ON o.id=q.order_id ORDER BY q.order_id LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
            $delete = $db->prepare('DELETE FROM search_outbox WHERE order_id=?');
            foreach ($rows as $row) {
                $search->replace($row);
                $delete->execute([$row['id']]);
            }
            if ($rows === []) { sleep(2); }
        } while (true);
    } catch (Throwable $error) {
        error_log('Indexer retry: ' . $error::class . ': ' . $error->getMessage());
        sleep(5);
    }
}
