<?php

declare(strict_types=1);

namespace genescu\components\http;

/**
 * Turns the query string of handler.php into filter criteria for SalesTable::filter().
 *
 * Only known parameters are read; columns and operators are fixed here, never taken
 * from the request.
 */
final class SalesFilterRequest
{
    private const int MAX_TEXT_LENGTH = 255;

    /**
     * @param array<mixed> $query usually $_GET
     *
     * @return array<string, array<string, string|float>>
     */
    public static function toCriteria(array $query): array
    {
        $criteria = [];

        $customer = self::text($query, 'customer');

        if ($customer !== null) {
            $criteria['customer_name']['LIKE%'] = $customer;
        }

        $product = self::text($query, 'product');

        if ($product !== null) {
            $criteria['product_name']['LIKE%'] = $product;
        }

        $min = self::positiveNumber($query, 'price_min');

        if ($min !== null) {
            $criteria['product_price']['>='] = $min;
        }

        $max = self::positiveNumber($query, 'price_max');

        if ($max !== null) {
            $criteria['product_price']['<='] = $max;
        }

        return $criteria;
    }

    /**
     * @param array<mixed> $query
     */
    private static function text(array $query, string $key): ?string
    {
        $value = $query[$key] ?? null;

        if (!is_string($value)) {
            return null; // missing, or an array such as ?customer[]=x
        }

        return mb_substr(trim($value), 0, self::MAX_TEXT_LENGTH);
    }

    /**
     * @param array<mixed> $query
     */
    private static function positiveNumber(array $query, string $key): ?float
    {
        $value = $query[$key] ?? null;

        if (!is_string($value) || !is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return $number > 0 && is_finite($number) ? $number : null;
    }
}
