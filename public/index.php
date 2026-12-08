<?php
declare(strict_types=1);
use App\{ApiException, Database, OrderRepository, Pagination, PriceService, SearchService, SoapOrders};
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
    if ($path === '/soap') {
        $wsdl = dirname(__DIR__) . '/docs/orders.wsdl';
        if ($method === 'GET' && array_key_exists('wsdl', $_GET)) {
            header('Content-Type: text/xml; charset=utf-8');
            echo str_replace('http://localhost:8080/soap', htmlspecialchars(getenv('SOAP_PUBLIC_URL') ?: 'http://localhost:8080/soap', ENT_XML1), file_get_contents($wsdl));
            exit;
        }
        if ($method !== 'POST') { throw new ApiException(405, 'Method not allowed'); }
        $body = file_get_contents('php://input', false, null, 0, 262145);
        if (!$body || strlen($body) > 262144 || str_contains($body, "\0") || !preg_match('//u', $body) || preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i', $body)) {
            http_response_code(500);
            header('Content-Type: text/xml; charset=utf-8');
            echo '<?xml version="1.0"?><SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"><SOAP-ENV:Body><SOAP-ENV:Fault><faultcode>SOAP-ENV:Client</faultcode><faultstring>Invalid SOAP request</faultstring></SOAP-ENV:Fault></SOAP-ENV:Body></SOAP-ENV:Envelope>';
            exit;
        }
        $server = new SoapServer($wsdl, ['cache_wsdl' => WSDL_CACHE_NONE, 'send_errors' => false]);
        try {
            $server->setObject(new SoapOrders(new OrderRepository(Database::connect())));
        } catch (Throwable $error) {
            error_log($error::class);
            $server->fault('Server', 'Database unavailable');
            exit;
        }
        $server->handle($body);
        exit;
    }
    if ($method !== 'GET') { throw new ApiException(405, 'Method not allowed'); }
    $result = match (true) {
        $path === '/health' => ['status' => Database::connect()->query('SELECT 1')->fetchColumn() ? 'ok' : 'unavailable'],
        $path === '/api/price' => (new PriceService())->get($_GET),
        $path === '/api/orders/statistics' => (new OrderRepository(Database::connect()))->statistics(is_string($_GET['group_by'] ?? 'month') ? ($_GET['group_by'] ?? 'month') : '', Pagination::fromQuery($_GET)),
        $path === '/api/orders/search' => (new SearchService())->search($_GET),
        preg_match('~^/api/orders/([1-9][0-9]{0,18})$~D', $path, $matches) === 1 => (new OrderRepository(Database::connect()))->get(filter_var($matches[1], FILTER_VALIDATE_INT) ?: throw new ApiException(400, 'Invalid order ID')),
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
