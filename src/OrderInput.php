<?php
declare(strict_types=1);
namespace App;

/** Validates and normalizes the public create-order contract. */
final class OrderInput
{
    public static function normalize(object $input): array
    {
        $name = self::text($input->name ?? null, 200, 'name');
        $locale = self::text($input->locale ?? null, 35, 'locale');
        if (!preg_match('/^[a-zA-Z]{2,8}(?:-[a-zA-Z0-9]{1,8})*$/D', $locale)) {
            throw new ApiException(400, 'Invalid locale');
        }
        $currency = $input->currency ?? 'EUR';
        if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new ApiException(400, 'Invalid currency');
        }
        $payType = filter_var($input->pay_type ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 32767]]);
        if ($payType === false) { throw new ApiException(400, 'Invalid pay_type'); }
        $description = isset($input->description) ? self::text($input->description, 1000, 'description') : null;
        $items = $input->items->item ?? [];
        if (is_object($items)) { $items = [$items]; }
        if (!is_array($items) || count($items) > 100) { throw new ApiException(400, 'Invalid items'); }
        $lines = [];
        foreach ($items as $item) {
            $id = filter_var($item->article_id ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
            if ($id === false) { throw new ApiException(400, 'Invalid article_id'); }
            $line = ['article_id' => $id];
            foreach (['amount', 'price', 'weight', 'packaging_count', 'pallet', 'packaging'] as $field) {
                $scale = $field === 'price' ? 4 : 6;
                $value = $item->$field ?? null;
                $line[$field] = self::decimal($value, $scale, in_array($field, ['amount', 'packaging_count', 'packaging'], true), $field);
            }
            $lines[] = $line;
        }
        return ['name' => $name, 'locale' => $locale, 'currency' => $currency, 'pay_type' => $payType, 'description' => $description, 'items' => $lines];
    }
    private static function text(mixed $value, int $max, string $field): string
    {
        if (!is_string($value) || !preg_match('/^.{1,' . $max . '}$/usD', trim($value))) { throw new ApiException(400, "Invalid $field"); }
        return trim($value);
    }
    private static function decimal(mixed $value, int $scale, bool $positive, string $field): string
    {
        if (!is_string($value) && !is_int($value)) { throw new ApiException(400, "Invalid $field"); }
        $value = (string) $value;
        if (!preg_match('/^[0-9]{1,' . (19 - $scale) . '}(?:\.[0-9]{1,' . $scale . '})?$/D', $value) || ($positive && (float) $value <= 0)) { throw new ApiException(400, "Invalid $field"); }
        return $value;
    }
}
