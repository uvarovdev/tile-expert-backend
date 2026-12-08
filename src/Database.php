<?php
declare(strict_types=1);
namespace App;
use PDO;

/** Creates a strict UTC database connection. */
final class Database
{
    public static function connect(): PDO
    {
        $pdo = new PDO(sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST') ?: 'db', getenv('DB_NAME') ?: 'tile_expert'), getenv('DB_USER') ?: 'tile', getenv('DB_PASSWORD') ?: 'local_dev_password', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }
}
