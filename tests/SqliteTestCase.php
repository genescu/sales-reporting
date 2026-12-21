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
    protected const SALES_JSON = __DIR__ . '/../src/imports/sales.json';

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
        return (int) $this->database->getConnection()->query('SELECT COUNT(*) FROM sale')->fetchColumn();
    }
}
