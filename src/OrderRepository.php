<?php
declare(strict_types=1);
namespace App;
use PDO;
use Throwable;

/** Persists order aggregates and reads their public projection. */
final readonly class OrderRepository
{
    public function __construct(private PDO $db) {}
    public function create(array $order): int
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('INSERT INTO orders (hash,token,name,locale,currency,pay_type,description) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([bin2hex(random_bytes(16)), bin2hex(random_bytes(32)), $order['name'], $order['locale'], $order['currency'], $order['pay_type'], $order['description']]);
            $id = (int) $this->db->lastInsertId();
            $stmt = $this->db->prepare('INSERT INTO orders_article (orders_id,article_id,amount,price,weight,packaging_count,pallet,packaging,currency) VALUES (?,?,?,?,?,?,?,?,?)');
            foreach ($order['items'] as $item) {
                $stmt->execute([$id, $item['article_id'], $item['amount'], $item['price'], $item['weight'], $item['packaging_count'], $item['pallet'], $item['packaging'], $order['currency']]);
            }
            $this->db->prepare('INSERT INTO search_outbox (order_id) VALUES (?)')->execute([$id]);
            $this->db->commit();
            return $id;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) { $this->db->rollBack(); }
            throw $error;
        }
    }
    public function get(int $id): array
    {
        $stmt = $this->db->prepare('SELECT id,number,status,name,description,locale,currency,pay_type,create_date,update_date FROM orders WHERE id = ?');
        $stmt->execute([$id]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($order === false) { throw new ApiException(404, 'Order not found'); }
        $stmt = $this->db->prepare('SELECT id,article_id,amount,price,price_eur,currency,measure,weight,packaging_count,pallet,packaging FROM orders_article WHERE orders_id = ? ORDER BY id');
        $stmt->execute([$id]);
        $order['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $order;
    }
    public function statistics(string $group, Pagination $page): array
    {
        $format = match ($group) {
            'day' => '%Y-%m-%d', 'month' => '%Y-%m', 'year' => '%Y',
            default => throw new ApiException(400, 'group_by must be day, month or year'),
        };
        $expression = "DATE_FORMAT(create_date, '$format')";
        $this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->db->beginTransaction();
        try {
            $total = (int) $this->db->query("SELECT COUNT(DISTINCT $expression) FROM orders")->fetchColumn();
            $stmt = $this->db->prepare("SELECT $expression AS period, COUNT(*) AS count FROM orders GROUP BY period ORDER BY period DESC LIMIT ? OFFSET ?");
            $stmt->bindValue(1, $page->perPage, PDO::PARAM_INT);
            $stmt->bindValue(2, $page->offset(), PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $this->db->commit();
            return ['group_by' => $group] + $page->result($rows, $total);
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }
}
