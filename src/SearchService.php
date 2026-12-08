<?php
declare(strict_types=1);
namespace App;

/** Manticore real-time index adapter using the HTTP API. */
final class SearchService
{
    public function initialize(): void
    {
        $this->request('/sql?mode=raw', 'CREATE TABLE IF NOT EXISTS order_search (name text, description text, number text, created_at timestamp) min_infix_len = \'3\'', 'text/plain');
    }
    public function replace(array $order): void
    {
        $this->request('/json/replace', json_encode(['index' => 'order_search', 'id' => (int) $order['id'], 'doc' => ['name' => $order['name'], 'description' => $order['description'] ?? '', 'number' => $order['number'] ?? '', 'created_at' => strtotime($order['create_date'] . ' UTC')]], JSON_THROW_ON_ERROR));
    }
    public function search(array $query): array
    {
        $match = self::queryClause($query['q'] ?? null);
        $page = Pagination::fromQuery($query);
        if ($page->offset() + $page->perPage > 10000) { throw new ApiException(400, 'Search window exceeds 10000 results'); }
        $response = $this->request('/json/search', json_encode(['index' => 'order_search', 'query' => $match, 'limit' => $page->perPage, 'offset' => $page->offset(), 'sort' => [['_score' => 'desc'], ['id' => 'asc']], 'options' => ['max_matches' => 10000]], JSON_THROW_ON_ERROR));
        $hits = $response['hits'] ?? null;
        if (!is_array($hits) || !isset($hits['total'], $hits['hits'])) { throw new ApiException(503, 'Search unavailable'); }
        $rows = array_map(static fn(array $hit): array => ['id' => (int) $hit['_id'], 'name' => $hit['_source']['name'], 'description' => $hit['_source']['description'], 'number' => $hit['_source']['number']], $hits['hits']);
        $total = is_array($hits['total']) ? (int) $hits['total']['value'] : (int) $hits['total'];
        return $page->result($rows, min($total, 10000)) + ['total_relation' => ($total > 10000 || ($hits['total_relation'] ?? 'eq') !== 'eq') ? 'gte' : 'eq'];
    }
    /**
     * Accept words and bounded wildcard terms, not arbitrary full-text operators.
     *
     * @throws ApiException If the query contains unsupported syntax.
     */
    public static function queryClause(mixed $query): array
    {
        if (!is_string($query) || strlen($query) > 800 || !preg_match('/^[\p{L}\p{N}*\s-]{1,200}$/uD', $query)) {
            throw new ApiException(400, 'Invalid search query');
        }
        $query = trim($query);
        if ($query === '*') {
            return ['match_all' => (object) []];
        }
        $terms = preg_split('/[\s-]+/u', $query, -1, PREG_SPLIT_NO_EMPTY);
        if (!$terms || count($terms) > 20) {
            throw new ApiException(400, 'Invalid search query');
        }
        foreach ($terms as $term) {
            if (!preg_match('/^\*?[\p{L}\p{N}]+\*?$/uD', $term)
                || (str_contains($term, '*') && !preg_match('/^\*?[\p{L}\p{N}]{3,}\*?$/uD', $term))) {
                throw new ApiException(400, 'Wildcard terms require at least three characters');
            }
        }
        // The allowed grammar excludes field selectors, negation and other operators.
        return ['query_string' => implode(' ', array_map('strtolower', $terms))];
    }

    private function request(string $path, string $body, string $contentType = 'application/json'): array
    {
        $curl = curl_init((getenv('SEARCH_URL') ?: 'http://search:9308') . $path);
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: ' . $contentType], CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 5]);
        $result = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        unset($curl);
        if (!is_string($result) || $status < 200 || $status >= 300) { throw new ApiException(503, 'Search unavailable'); }
        $json = json_decode($result, true);
        if (!is_array($json) || !empty($json['error']) || !empty($json[0]['error'])) { throw new ApiException(503, 'Search unavailable'); }
        return $json;
    }
}
