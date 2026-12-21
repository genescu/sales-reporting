<?php

declare(strict_types=1);

namespace genescu\components\tests;

use genescu\components\Database;
use genescu\components\DatabaseConfig;
use genescu\components\managers\DatabaseManager;
use genescu\components\managers\SalesManager;
use PHPUnit\Framework\TestCase;

/**
 * Base class: a fresh in-memory SQLite database with the application schema.
 */
abstract class SqliteTestCase extends TestCase
{
    protected const SALES_JSON = __DIR__.'/../src/imports/sales.json';

    protected Database $database;

    protected function setUp(): void
    {
        $this->database = new Database(DatabaseConfig::sqlite(':memory:'));
        (new DatabaseManager($this->database))->createAll();
    }

    protected function importSampleSales(): int
    {
        return (new SalesManager($this->database))->importSalesData(self::SALES_JSON);
    }

    protected function countSales(): int
    {
        $count = $this->column('SELECT COUNT(*) FROM sale')[0] ?? null;
        self::assertIsInt($count);

        return $count;
    }

    /**
     * The first column of every row a query returns.
     *
     * @return list<mixed>
     */
    protected function column(string $sql): array
    {
        $statement = $this->database->getConnection()->query($sql);
        self::assertNotFalse($statement);

        return array_values($statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * One string column of every row, failing the test on a value of another type.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<string>
     */
    protected static function strings(array $rows, string $column): array
    {
        $values = [];

        foreach ($rows as $row) {
            $value = $row[$column] ?? null;
            self::assertIsString($value);
            $values[] = $value;
        }

        return $values;
    }
}
