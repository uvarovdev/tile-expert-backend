<?php
declare(strict_types=1);
use App\{ApiException, Database, PriceService};
require dirname(__DIR__) . '/src/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, SOAPAction');
$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($method === 'OPTIONS') { http_response_code(204); exit; }
try {
    if ($method !== 'GET') { throw new ApiException(405, 'Method not allowed'); }
    $result = match (true) {
        $path === '/health' => ['status' => Database::connect()->query('SELECT 1')->fetchColumn() ? 'ok' : 'unavailable'],
        $path === '/api/price' => (new PriceService())->get($_GET),
        default => throw new ApiException(404, 'Endpoint not found'),
    };
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    http_response_code($error instanceof ApiException ? $error->status : 500);
    header('Content-Type: application/json; charset=utf-8');
    if (!$error instanceof ApiException) { error_log($error::class); }
    echo json_encode(['error' => $error instanceof ApiException ? $error->getMessage() : 'Internal server error'], JSON_THROW_ON_ERROR);
}
