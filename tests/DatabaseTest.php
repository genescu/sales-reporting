<?php

declare(strict_types=1);

namespace genescu\components\tests;

use InvalidArgumentException;

final class DatabaseTest extends SqliteTestCase
{
    public function testSchemaHasTheThreeTables(): void
    {
        $tables = $this->database->getConnection()
            ->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
            ->fetchAll(\PDO::FETCH_COLUMN);

        self::assertSame(['customer', 'product', 'sale'], $tables);
    }

    public function testInsertAndFilterUsePreparedValues(): void
    {
        $this->database->setTable('product');
        $this->database->insert(['product_name' => "Robert'); DROP TABLE product; --", 'product_price' => '9.50']);

        $rows = $this->database->filter(['product_name' => ['LIKE%' => "Robert'"]]);

        self::assertCount(1, $rows);
        self::assertSame("Robert'); DROP TABLE product; --", $rows[0]['product_name']);
    }

    public function testFilterWithoutCriteriaReturnsNoRows(): void
    {
        $this->importSampleSales();
        $this->database->setTable('sale');

        self::assertSame([], $this->database->filter([]));
    }

    public function testLikeWildcardsInInputAreLiteral(): void
    {
        $this->database->setTable('product');
        $this->database->insert(['product_name' => 'Alpha', 'product_price' => '1.00']);
        $this->database->insert(['product_name' => '%Beta', 'product_price' => '2.00']);

        self::assertSame([], $this->database->filter(['product_name' => ['LIKE%' => '_lpha']]));
        self::assertSame(['%Beta'], array_column($this->database->filter(['product_name' => ['LIKE%' => '%']]), 'product_name'));
    }

    public function testUnknownOperatorIsRejected(): void
    {
        $this->database->setTable('sale');
        $this->expectException(InvalidArgumentException::class);
        $this->database->filter(['product_price' => ['OR 1=1 --' => 1]]);
    }

    public function testInvalidColumnIsRejected(): void
    {
        $this->database->setTable('sale');
        $this->expectException(InvalidArgumentException::class);
        $this->database->filter(['product_price` OR 1=1 --' => ['=' => 1]]);
    }

    public function testInvalidTableIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->database->setTable('sale; DROP TABLE sale');
    }

    public function testRollBackDiscardsInsertsOfTheTransaction(): void
    {
        $this->database->setTable('product');
        $this->database->beginTransaction();
        $this->database->insert(['product_name' => 'Temporary', 'product_price' => '1.00']);
        $this->database->rollBack();

        self::assertSame([], $this->database->filter(['product_name' => ['=' => 'Temporary']]));
    }
}
