<?php

declare(strict_types=1);

namespace genescu\components\managers;

use genescu\components\Database;
use genescu\components\DatabaseConfig;

/**
 * Creates the database and the product, customer and sale tables (idempotent).
 */
final class DatabaseManager
{
    public function __construct(private readonly Database $database)
    {
    }

    public function createAll(): void
    {
        $this->createDatabase();
        $this->createProductTable();
        $this->createCustomerTable();
        $this->createSaleTable();
    }

    public function createDatabase(): void
    {
        $this->database->createDatabase();
    }

    public function createProductTable(): void
    {
        $this->execute("CREATE TABLE IF NOT EXISTS product (
            product_id {$this->primaryKey()},
            product_name VARCHAR(255) NOT NULL,
            product_price DECIMAL(10, 2) NOT NULL
        )");
    }

    public function createCustomerTable(): void
    {
        $this->execute("CREATE TABLE IF NOT EXISTS customer (
            customer_id {$this->primaryKey()},
            customer_name VARCHAR(255) NOT NULL,
            customer_mail VARCHAR(255) NOT NULL
        )");
    }

    public function createSaleTable(): void
    {
        $this->execute("CREATE TABLE IF NOT EXISTS sale (
            sale_id {$this->primaryKey()},
            customer_id INT NULL,
            customer_name VARCHAR(255) NOT NULL,
            customer_mail VARCHAR(255) NOT NULL,
            product_id INT NOT NULL,
            product_name VARCHAR(255) NOT NULL,
            product_price DECIMAL(10, 2) NOT NULL,
            sale_date DATETIME NOT NULL
        )");
    }

    private function primaryKey(): string
    {
        return $this->database->getDriver() === DatabaseConfig::DRIVER_SQLITE
            ? 'INTEGER PRIMARY KEY AUTOINCREMENT'
            : 'INT AUTO_INCREMENT PRIMARY KEY';
    }

    private function execute(string $sql): void
    {
        $this->database->useDatabase();
        $this->database->getConnection()->exec($sql);
    }
}
