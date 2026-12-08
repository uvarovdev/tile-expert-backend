<?php
declare(strict_types=1);
use App\{ApiException, OrderInput, Pagination, PriceParser, PriceService, SearchService};
require dirname(__DIR__) . '/src/bootstrap.php';
$count = 0;
function same(mixed $expected, mixed $actual): void {
    global $count;
    if ($expected !== $actual) { throw new RuntimeException(var_export([$expected, $actual], true)); }
    ++$count;
}
function rejects(callable $fn, int $status): void {
    try { $fn(); } catch (ApiException $error) { same($status, $error->status); return; }
    throw new RuntimeException('Expected an API exception');
}
$parser = new PriceParser();
// Minimal fixture derived from the captured page; no session data or unrelated HTML.
$path = '/it/tile/marca-corona/arteseta/a/k263-arteseta-camoscio-s000628660';
$neighbor = '/it/tile/marca-corona/arteseta/a/k280-arteseta-camoscio-spigolo-s000628675';
$state = ['slider' => ['type' => 'a', 'currencyCode' => 'EUR', 'elementId' => 1451883679, 'elements' => [
    1451883697 => ['id' => 1451883697, 'priceEuroIt' => 63.99],
    1451883679 => ['id' => 1451883679, 'ssLink' => $path, 'priceEuroIt' => 59.99, 'priceMqEuroIt' => 59.99, 'priceDiscounts' => [['priceEuroIt' => 53.99]], 'discountsAmount' => [['woVATPrice' => 49.17]]],
    1451883727 => ['id' => 1451883727, 'ssLink' => $neighbor, 'priceEuroIt' => 12.5, 'priceMqEuroIt' => 2083.33],
]]];
function priceFixture(array $state): string {
    return '<html><script type="application/ld+json">{"offers":{"price":"107.98"}}</script><script type="application/json" data-js-react-on-rails-store="appStore">' . json_encode($state, JSON_THROW_ON_ERROR) . '</script></html>';
}
same(59.99, $parser->parse(priceFixture($state), $path));
rejects(fn() => $parser->parse(priceFixture($state), $neighbor), 502);
$other = $state; $other['slider']['elementId'] = 1451883727;
same(12.5, $parser->parse(priceFixture($other), $neighbor));
foreach ([44.5, 29.5, 20.69, 39, 1234.56, 19.25] as $price) {
    $other = $state; $other['slider']['elements'][1451883679]['priceEuroIt'] = $price;
    same((float) $price, $parser->parse(priceFixture($other), $path));
}
foreach ([null, 0, -1, '59.99', true, []] as $price) {
    $other = $state; $other['slider']['elements'][1451883679]['priceEuroIt'] = $price;
    rejects(fn() => $parser->parse(priceFixture($other), $path), 502);
}
$other = $state; $other['slider']['currencyCode'] = 'PLN';
rejects(fn() => $parser->parse(priceFixture($other), $path), 502);
$other = $state; $other['slider']['elementId'] = 123;
rejects(fn() => $parser->parse(priceFixture($other), $path), 502);
rejects(fn() => $parser->parse('<title>Just a moment...</title>', $path), 502);
rejects(fn() => $parser->parse('<script type="application/json" data-js-react-on-rails-store="appStore">{</script>', $path), 502);
rejects(fn() => $parser->parse(priceFixture($state) . priceFixture($state), $path), 502);
same('https://tile.expert/it/tile/a/b/a/c', PriceService::url(['factory'=>'a','collection'=>'b','article'=>'c']));
rejects(fn() => PriceService::url(['factory'=>'../evil','collection'=>'b','article'=>'c']), 400);
rejects(fn() => PriceService::url(['factory'=>['a'],'collection'=>'b','article'=>'c']), 400);
$page = Pagination::fromQuery(['page'=>'2','per_page'=>'2']);
same(2, $page->offset());
same(['page'=>2,'per_page'=>2,'total'=>5,'total_pages'=>3,'data'=>[]], $page->result([],5));
rejects(fn() => Pagination::fromQuery(['page'=>'0']), 400);
rejects(fn() => Pagination::fromQuery(['per_page'=>'101']), 400);
rejects(fn() => Pagination::fromQuery(['page'=>['1']]), 400);
$order = OrderInput::normalize((object)['name'=>' Test ','locale'=>'it-IT','pay_type'=>1]);
same('Test', $order['name']); same('EUR', $order['currency']); same([], $order['items']);
rejects(fn() => OrderInput::normalize((object)['name'=>'','locale'=>'it-IT','pay_type'=>1]), 400);
rejects(fn() => OrderInput::normalize((object)['name'=>'Test','locale'=>'it-IT','pay_type'=>1,'currency'=>'eur']), 400);
rejects(fn() => OrderInput::normalize((object)['name'=>'Test','locale'=>'it-IT']), 400);
$item = (object)['article_id'=>1,'amount'=>'1.800000','price'=>'59.9900','weight'=>'2','packaging_count'=>'1','pallet'=>'0','packaging'=>'1'];
$input = (object)['name'=>'Test','locale'=>'it-IT','pay_type'=>1,'items'=>(object)['item'=>$item]];
same('59.9900', OrderInput::normalize($input)['items'][0]['price']);
$item->amount = '0'; rejects(fn() => OrderInput::normalize($input), 400);
same(['query_string'=>'arteseta'], SearchService::queryClause('Arteseta'));
same(['query_string'=>'arte*'], SearchService::queryClause('arte*'));
same(['query_string'=>'*seta'], SearchService::queryClause('*seta'));
same(['query_string'=>'*tese* ceramic'], SearchService::queryClause('*tese* ceramic'));
same(['query_string'=>'demo 005'], SearchService::queryClause('DEMO-005'));
same('{"match_all":{}}', json_encode(SearchService::queryClause('*')));
foreach (['**','a*','*ab*','@name test','foo | bar','foo*bar','-','   ',['x']] as $invalid) {
    rejects(fn() => SearchService::queryClause($invalid), 400);
}
echo "PASS: $count assertions\n";
