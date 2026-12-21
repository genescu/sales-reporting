<?php

declare(strict_types=1);

namespace genescu\components\tests;

use genescu\components\http\SalesFilterRequest;
use PHPUnit\Framework\TestCase;

final class SalesFilterRequestTest extends TestCase
{
    public function testMapsKnownParameters(): void
    {
        self::assertSame([
            'customer_name' => ['LIKE%' => 'Erika'],
            'product_name' => ['LIKE%' => 'Clean'],
            'product_price' => ['>=' => 10.5, '<=' => 50.0],
        ], SalesFilterRequest::toCriteria(
            ['customer' => ' Erika ', 'product' => 'Clean', 'price_min' => '10.5', 'price_max' => '50', 'other' => 'x']
        ));
    }

    public function testIgnoresInvalidValues(): void
    {
        self::assertSame([], SalesFilterRequest::toCriteria([
            'customer' => ['array'],
            'price_min' => 'abc',
            'price_max' => '-5',
        ]));
    }

    public function testLimitsTextLength(): void
    {
        $criteria = SalesFilterRequest::toCriteria(['customer' => str_repeat('a', 1000)]);

        $customer = $criteria['customer_name']['LIKE%'];
        self::assertIsString($customer);
        self::assertSame(255, mb_strlen($customer));
    }
}
