<?php
declare(strict_types=1);
namespace App;

/** Fetches public article HTML through the internal browser service. */
final class PriceService
{
    /**
     * Build the fixed upstream URL from validated article slugs.
     *
     * @param array $query The article query parameters.
     * @return string The Italian article URL.
     * @throws ApiException If any slug is invalid.
     */
    public static function url(array $query): string
    {
        $parts = [];
        foreach (['factory', 'collection', 'article'] as $field) {
            $value = $query[$field] ?? null;
            if (!is_string($value) || !preg_match('/^[a-z0-9][a-z0-9-]{0,199}$/D', $value)) {
                throw new ApiException(400, "Invalid $field");
            }
            $parts[] = $value;
        }
        return sprintf('https://tile.expert/it/tile/%s/%s/a/%s', ...$parts);
    }

    /**
     * Retrieve and parse the requested article's current retail price.
     *
     * @param array $query The article query parameters.
     * @return array The retail price and article identity.
     * @throws ApiException If the article or upstream response is invalid.
     */
    public function get(array $query): array
    {
        $path = (string) parse_url(self::url($query), PHP_URL_PATH);
        $endpoint = rtrim(getenv('PRICE_BROWSER_URL') ?: 'http://browser:3000', '/')
            . '/html?' . http_build_query(['path' => $path], '', '&', PHP_QUERY_RFC3986);
        $body = '';
        $curl = curl_init($endpoint);
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 55,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 5_000_000) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        unset($curl);
        if ($ok === false) {
            throw new ApiException(502, 'Price browser unavailable');
        }
        if ($status === 404) {
            throw new ApiException(404, 'Article not found');
        }
        if ($status === 503) {
            throw new ApiException(503, 'Price browser busy');
        }
        if ($status !== 200) {
            throw new ApiException(502, 'Tile.Expert unavailable');
        }
        return [
            'price' => (new PriceParser())->parse($body, $path),
            'factory' => $query['factory'],
            'collection' => $query['collection'],
            'article' => $query['article'],
        ];
    }
}
