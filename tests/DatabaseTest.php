<?php

declare(strict_types=1);

namespace genescu\components\tests;

use genescu\components\Database;
use genescu\components\DatabaseConfig;
use genescu\components\exceptions\InvalidQueryException;
use genescu\components\exceptions\NotConnectedException;

final class DatabaseTest extends SqliteTestCase
{
    public function testSchemaHasTheThreeTables(): void
    {
        $tables = $this->column("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");

        self::assertSame(['customer', 'product', 'sale'], $tables);
    }

    public function testInsertAndFilterUsePreparedValues(): void
    {
        $this->database->insert('product', ['product_name' => "Robert'); DROP TABLE product; --", 'product_price' => '9.50']);

        $rows = $this->database->filter('product', ['product_name' => ['LIKE%' => "Robert'"]]);

        self::assertCount(1, $rows);
        self::assertSame("Robert'); DROP TABLE product; --", $rows[0]['product_name']);
    }

    public function testFilterWithoutCriteriaReturnsNoRows(): void
    {
        $this->importSampleSales();

        self::assertSame([], $this->database->filter('sale', []));
    }

    public function testComparisonOperatorsBindTheirValues(): void
    {
        $this->database->insert('product', ['product_name' => 'Cheap', 'product_price' => '1.00']);
        $this->database->insert('product', ['product_name' => 'Dear', 'product_price' => '9.00']);

        self::assertSame(['Dear'], array_column($this->database->filter('product', ['product_price' => ['>' => 1]]), 'product_name'));
        self::assertSame(['Cheap'], array_column($this->database->filter('product', ['product_price' => ['<' => 9]]), 'product_name'));
        self::assertSame(['Cheap'], array_column($this->database->filter('product', ['product_name' => ['=' => 'Cheap']]), 'product_name'));
    }

    public function testLikeWildcardsInInputAreLiteral(): void
    {
        $this->database->insert('product', ['product_name' => 'Alpha', 'product_price' => '1.00']);
        $this->database->insert('product', ['product_name' => '%Beta', 'product_price' => '2.00']);
        $this->database->insert('product', ['product_name' => 'Gamma!', 'product_price' => '3.00']);

        self::assertSame([], $this->database->filter('product', ['product_name' => ['LIKE%' => '_lpha']]));
        self::assertSame(['%Beta'], array_column($this->database->filter('product', ['product_name' => ['LIKE%' => '%']]), 'product_name'));
        self::assertSame(['Gamma!'], array_column($this->database->filter('product', ['product_name' => ['LIKE%' => 'Gamma!']]), 'product_name'));
    }

    public function testUnknownOperatorIsRejected(): void
    {
        $this->expectException(InvalidQueryException::class);
        $this->expectExceptionMessage('Operator "OR 1=1 --" is not allowed.');
        $this->database->filter('sale', ['product_price' => ['OR 1=1 --' => 1]]);
    }

    public function testInvalidColumnIsRejected(): void
    {
        $this->expectException(InvalidQueryException::class);
        $this->expectExceptionMessage('Invalid identifier "product_price` OR 1=1 --".');
        $this->database->filter('sale', ['product_price` OR 1=1 --' => ['=' => 1]]);
    }

    public function testInvalidTableIsRejected(): void
    {
        $this->expectException(InvalidQueryException::class);
        $this->database->filter('sale; DROP TABLE sale', ['sale_id' => ['=' => 1]]);
    }

    public function testIdentifierLongerThan64CharactersIsRejected(): void
    {
        $this->expectException(InvalidQueryException::class);
        $this->database->insert(str_repeat('a', 65), ['product_name' => 'x']);
    }

    public function testEmptyInsertIsRejected(): void
    {
        $this->expectException(InvalidQueryException::class);
        $this->expectExceptionMessage('Nothing to insert.');
        $this->database->insert('product', []);
    }

    public function testConnectionIsRequiredBeforeUse(): void
    {
        $database = new Database(DatabaseConfig::sqlite(':memory:'));

        $this->expectException(NotConnectedException::class);
        $database->getConnection();
    }

    public function testConnectTwiceKeepsTheSameConnection(): void
    {
        $connection = $this->database->getConnection();
        $this->database->connect();

        self::assertSame($connection, $this->database->getConnection());
        self::assertSame(DatabaseConfig::DRIVER_SQLITE, $this->database->getDriver());
    }

    public function testRollBackDiscardsInsertsOfTheTransaction(): void
    {
        $this->database->beginTransaction();
        $this->database->beginTransaction(); // a second call joins the open transaction
        $this->database->insert('product', ['product_name' => 'Temporary', 'product_price' => '1.00']);
        $this->database->rollBack();
        $this->database->rollBack(); // nothing left to roll back

        self::assertSame([], $this->database->filter('product', ['product_name' => ['=' => 'Temporary']]));
    }

    public function testCommitKeepsInsertsOfTheTransaction(): void
    {
        $this->database->beginTransaction();
        $this->database->insert('product', ['product_name' => 'Kept', 'product_price' => '1.00']);
        $this->database->commit();
        $this->database->commit(); // nothing left to commit

        self::assertFalse($this->database->getConnection()->inTransaction());
        self::assertCount(1, $this->database->filter('product', ['product_name' => ['=' => 'Kept']]));
    }
}
