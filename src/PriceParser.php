<?php
declare(strict_types=1);
namespace App;

/** Extracts the selected article's Italian retail price from the page state. */
final class PriceParser
{
    /**
     * Read the retail price in the article's sales unit, including VAT.
     *
     * @param string $html The upstream HTML response.
     * @param string $expectedPath The requested Italian article path.
     * @return float The positive retail EUR price.
     * @throws ApiException If the article identity, currency or price is invalid.
     */
    public function parse(string $html, string $expectedPath): float
    {
        // Extract only the explicitly marked JSON script; do not execute JavaScript.
        preg_match_all('~<script\b([^>]*)>(.*?)</script\s*>~is', $html, $scripts, PREG_SET_ORDER);
        $stores = [];
        foreach ($scripts as $script) {
            if (preg_match('~\sdata-js-react-on-rails-store\s*=\s*([\x22\x27])appStore\1(?=\s|$)~i', $script[1])
                && preg_match('~\stype\s*=\s*([\x22\x27])application/json\1(?=\s|$)~i', $script[1])) {
                $stores[] = $script[2];
            }
        }
        if (count($stores) !== 1) {
            throw new ApiException(502, 'Article price markup not recognized');
        }
        try {
            $data = json_decode($stores[0], true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ApiException(502, 'Invalid upstream article data');
        }
        $slider = $data['slider'] ?? null;
        if (!is_array($slider) || ($slider['type'] ?? null) !== 'a'
            || ($slider['currencyCode'] ?? null) !== 'EUR') {
            throw new ApiException(502, 'Invalid upstream article data');
        }
        $id = $slider['elementId'] ?? null;
        if ((!is_int($id) && !(is_string($id) && ctype_digit($id))) || !is_array($slider['elements'] ?? null)) {
            throw new ApiException(502, 'Invalid upstream article data');
        }
        $article = $slider['elements'][$id] ?? null;
        if (!is_array($article) || (string) ($article['id'] ?? '') !== (string) $id
            || ($article['ssLink'] ?? null) !== $expectedPath) {
            throw new ApiException(502, 'Upstream article does not match request');
        }
        $price = $article['priceEuroIt'] ?? null;
        if ((!is_int($price) && !is_float($price)) || !is_finite((float) $price) || $price <= 0) {
            throw new ApiException(502, 'Invalid upstream price');
        }
        return (float) $price;
    }
}
