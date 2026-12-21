<?php

declare(strict_types=1);

namespace genescu\components\tests;

use genescu\components\http\SalesFilterRequest;
use genescu\components\models\SalesTable;

final class SalesTableTest extends SqliteTestCase
{
    private SalesTable $salesTable;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importSampleSales();
        $this->salesTable = new SalesTable($this->database);
    }

    public function testFilterByCustomerPrefix(): void
    {
        $rows = $this->salesTable->filter(SalesFilterRequest::toCriteria(['customer' => 'Erika']));

        self::assertNotEmpty($rows);

        foreach (self::strings($rows, 'customer_name') as $customer) {
            self::assertStringStartsWith('Erika', $customer);
        }
    }

    public function testFilterByProductPrefix(): void
    {
        $rows = $this->salesTable->filter(SalesFilterRequest::toCriteria(['product' => 'Refactoring']));

        self::assertSame(['Refactoring: Improving the Design of Existing Code'], array_values(array_unique(self::strings($rows, 'product_name'))));
    }

    public function testEmptyTextFiltersReturnAllSales(): void
    {
        // What the browser sends when every field is empty.
        $rows = $this->salesTable->filter(SalesFilterRequest::toCriteria(
            ['customer' => '', 'product' => '', 'price_min' => '', 'price_max' => '']
        ));

        self::assertCount($this->countSales(), $rows);
    }

    public function testFilterByPriceRange(): void
    {
        $rows = $this->salesTable->filter(SalesFilterRequest::toCriteria(
            ['customer' => '', 'price_min' => '20', 'price_max' => '30']
        ));

        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            self::assertIsNumeric($row['product_price']);
            self::assertGreaterThanOrEqual(20, (float) $row['product_price']);
            self::assertLessThanOrEqual(30, (float) $row['product_price']);
        }
    }

    public function testNoMatchReturnsEmptyArray(): void
    {
        $rows = $this->salesTable->filter(SalesFilterRequest::toCriteria(
            ['customer' => 'Nonexistent Customer', 'product' => 'Nonexistent Product']
        ));

        self::assertSame([], $rows);
    }

    public function testNoCriteriaReturnsEmptyArray(): void
    {
        self::assertSame([], $this->salesTable->filter([]));
    }
}
