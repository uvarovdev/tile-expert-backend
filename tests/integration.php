<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
function verify(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function get(string $path, int $expected = 200): array {
    $curl = curl_init('http://app' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10]);
    $body = curl_exec($curl); $status = curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
    verify($status === $expected, "$path returned $status: $body");
    return json_decode($body,true,512,JSON_THROW_ON_ERROR);
}
verify(get('/health')['status'] === 'ok', 'Health');
verify(get('/api/orders/statistics?group_by=month&page=1&per_page=1')['total_pages'] >= 3, 'Pagination');
$days = get('/api/orders/statistics?group_by=day')['data'];
verify(in_array(['period'=>'2026-01-01','count'=>2], $days, true), 'Daily grouping');
verify(in_array(['period'=>'2024-02-29','count'=>1], $days, true), 'Leap-day grouping');
verify(in_array(['period'=>'2025-01-01','count'=>1], $days, true), 'Identical month/day in another year');
$months = get('/api/orders/statistics?group_by=month')['data'];
verify(in_array(['period'=>'2025-01','count'=>1], $months, true) && in_array(['period'=>'2026-01','count'=>2], $months, true), 'Cross-year month grouping');
$years = get('/api/orders/statistics?group_by=year')['data'];
verify(in_array(['period'=>'2024','count'=>1], $years, true) && in_array(['period'=>'2025','count'=>2], $years, true), 'Yearly grouping');
$report = get('/api/orders/statistics?group_by=month&per_page=2');
verify($report['total'] === count($months) && $report['total_pages'] === (int) ceil(count($months)/2), 'Total counts groups');
$last = get('/api/orders/statistics?group_by=month&per_page=2&page=' . $report['total_pages']);
verify($last['data'] === array_slice($months, ($report['total_pages']-1)*2), 'Last page and deterministic order');
$db = App\Database::connect();
// Only the statistics column is needed. The temporary table is connection-local.
$db->exec('CREATE TEMPORARY TABLE orders (create_date DATETIME NOT NULL) ENGINE=InnoDB');
try {
    $empty = (new App\OrderRepository($db))->statistics('day', new App\Pagination(1, 20));
    verify($empty['total'] === 0 && $empty['total_pages'] === 0 && $empty['data'] === [], 'Empty statistics');
} finally {
    $db->exec('DROP TEMPORARY TABLE orders');
}
verify(get('/api/orders/statistics?page=99999')['data'] === [], 'Empty page');
get('/api/orders/statistics?group_by=invalid',400); get('/api/orders/999999999',404); get('/api/price?factory=bad%2Fslug',400);
$xml = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY test SYSTEM "file:///etc/passwd">]><x>&test;</x>';
$curl = curl_init('http://app/soap');
curl_setopt_array($curl, [CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$xml,CURLOPT_HTTPHEADER=>['Content-Type: text/xml'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10]);
$faultBody = curl_exec($curl);
verify(curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 500 && is_string($faultBody) && str_contains($faultBody, 'Invalid SOAP request'), 'SOAP rejects DOCTYPE');
$soap = new SoapClient('http://app/soap?wsdl', ['location'=>'http://app/soap','cache_wsdl'=>WSDL_CACHE_NONE,'exceptions'=>true]);
try { $soap->CreateOrder(['name'=>'','locale'=>'it-IT','pay_type'=>1]); throw new RuntimeException('SOAP must reject invalid name'); } catch (SoapFault $fault) { verify(str_contains($fault->faultcode,'Client'),'Client fault'); }
$name = 'Integration ceramic ' . bin2hex(random_bytes(5));
$created = $soap->CreateOrder(['name'=>$name,'locale'=>'it-IT','pay_type'=>1,'items'=>['item'=>[['article_id'=>123,'amount'=>'1.8','price'=>'59.99','weight'=>'2','packaging_count'=>'1','pallet'=>'0','packaging'=>'1']]]]);
$order = get('/api/orders/' . $created->id);
verify($order['name'] === $name && count($order['items']) === 1 && $order['items'][0]['price'] === '59.9900','SOAP persistence');
verify(!array_key_exists('token', $order) && !array_key_exists('hash', $order), 'Secrets excluded');
// Force the second line insert to fail after the header and first line were inserted.
$rollbackName = 'Rollback ' . bin2hex(random_bytes(5));
$line = ['article_id'=>1,'amount'=>'1','price'=>'10','weight'=>'1','packaging_count'=>'1','pallet'=>'0','packaging'=>'1'];
$broken = array_replace($line, ['price'=>null]);
$failed = false;
try {
    (new App\OrderRepository($db))->create(['name'=>$rollbackName,'locale'=>'it-IT','currency'=>'EUR','pay_type'=>1,'description'=>null,'items'=>[$line,$broken]]);
} catch (PDOException) { $failed = true; }
verify($failed, 'Invalid second line must fail');
$check = $db->prepare('SELECT COUNT(*) FROM orders WHERE name=?');
$check->execute([$rollbackName]);
verify((int) $check->fetchColumn() === 0, 'Order transaction rolls back');
$indexed = false;
for ($i=0;$i<30;$i++) {
    try { $results = get('/api/orders/search?q=' . urlencode($name)); $indexed = in_array((int)$created->id,array_column($results['data'],'id'),true); } catch (RuntimeException) { /* The index may still be starting. */ }
    if ($indexed) { break; } sleep(2);
}
verify($indexed, 'New order is searchable');
$unique = substr($name, strrpos($name, ' ') + 1);
foreach (['cer*','*amic','*ram*'] as $wildcard) {
    $hits = get('/api/orders/search?q=' . urlencode($wildcard . ' ' . $unique));
    verify(in_array((int)$created->id, array_column($hits['data'],'id'), true), 'Wildcard: ' . $wildcard);
}
verify(get('/api/orders/search?q=%2A')['total'] >= 1, 'Match all');
get('/api/orders/search?q=a%2A',400);
get('/api/orders/search?q=%40name',400);
echo "PASS: HTTP, SOAP, MySQL and Manticore integration\n";
