<?php

declare(strict_types=1);

namespace genescu\components\tests;

use genescu\components\Database;
use genescu\components\DatabaseConfig;
use genescu\components\http\SalesFilterRequest;
use genescu\components\managers\DatabaseManager;
use genescu\components\managers\SalesManager;
use genescu\components\models\SalesTable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The same layer against a real MySQL / MariaDB server. Skipped unless TEST_MYSQL_HOST is set:
 *
 *     TEST_MYSQL_HOST=127.0.0.1 TEST_MYSQL_USER=demo_user TEST_MYSQL_PASS=demo_password vendor/bin/phpunit --group mysql
 *
 * Optional: TEST_MYSQL_PORT (3306) and TEST_MYSQL_DATABASE (sales_system_test). The database is created for every
 * test and dropped after it, so its name must end in "_test"; the user needs rights on that database only.
 */
#[Group('mysql')]
final class MysqlIntegrationTest extends TestCase
{
    private const string SALES_JSON = __DIR__.'/../src/imports/sales.json';

    private Database $database;

    private string $name;

    private string $file = '';

    protected function setUp(): void
    {
        $host = self::env('TEST_MYSQL_HOST');

        if ($host === '') {
            self::markTestSkipped('TEST_MYSQL_HOST is not set: no MySQL server to test against.');
        }

        $this->name = self::env('TEST_MYSQL_DATABASE', 'sales_system_test');

        if (!str_ends_with($this->name, '_test')) {
            self::fail('TEST_MYSQL_DATABASE must end in "_test": the tests drop and recreate it.');
        }

        $this->database = new Database(new DatabaseConfig(
            DatabaseConfig::DRIVER_MYSQL,
            $this->name,
            $host,
            (int) self::env('TEST_MYSQL_PORT', '3306'),
            self::env('TEST_MYSQL_USER'),
            self::env('TEST_MYSQL_PASS'),
        ));
        $this->database->connect();
        $this->database->getConnection()->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $this->name));
        (new DatabaseManager($this->database))->createAll();
    }

    protected function tearDown(): void
    {
        if ($this->file !== '' && is_file($this->file)) {
            unlink($this->file);
        }

        // Leave nothing behind on the server: the database exists only while a test runs.
        if (isset($this->database)) {
            $this->database->getConnection()->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $this->name));
        }
    }

    public function testCreateAllMakesTheDatabaseAndTheThreeTables(): void
    {
        self::assertSame(
            ['customer', 'product', 'sale'],
            $this->column(sprintf(
                "SELECT table_name FROM information_schema.tables WHERE table_schema = '%s' ORDER BY table_name",
                $this->name
            ))
        );
    }

    public function testImportLinksEverySaleToOneCustomerPerMailAddress(): void
    {
        $sales = json_decode((string) file_get_contents(self::SALES_JSON), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($sales);

        self::assertSame(\count($sales), (new SalesManager($this->database))->importSalesData(self::SALES_JSON));
        self::assertSame([\count($sales)], $this->column('SELECT COUNT(*) FROM sale'));
        self::assertSame([0], $this->column('SELECT COUNT(*) FROM sale WHERE customer_id IS NULL'));
        self::assertSame(
            $this->column('SELECT COUNT(DISTINCT customer_mail) FROM sale'),
            $this->column('SELECT COUNT(*) FROM customer')
        );
    }

    public function testADatabaseErrorRollsBackTheWholeImportIncludingNewCustomers(): void
    {
        $sale = [
            'sale_id' => '7', 'customer_name' => 'A', 'customer_mail' => 'a@example.com', 'product_id' => 1,
            'product_name' => 'Book', 'product_price' => '9.99', 'sale_date' => '2024-01-02 03:04:05',
        ];
        $this->file = (string) tempnam(sys_get_temp_dir(), 'sales');
        file_put_contents($this->file, json_encode([$sale, ['customer_mail' => 'b@example.com'] + $sale]));

        try {
            (new SalesManager($this->database))->importSalesData($this->file);
            self::fail('Expected a database error.');
        } catch (\PDOException $pdoException) {
            self::assertStringContainsString('Duplicate entry', $pdoException->getMessage());
        }

        self::assertSame([0], $this->column('SELECT COUNT(*) FROM sale'));
        self::assertSame([0], $this->column('SELECT COUNT(*) FROM customer'));
        self::assertFalse($this->database->getConnection()->inTransaction());
    }

    public function testFiltersUsePrefixesLiterallyAndPriceRanges(): void
    {
        foreach ([['a_b', '10.00'], ['axb', '20.00'], ['a%c', '30.00']] as $id => [$customer, $price]) {
            $this->database->insert('sale', [
                'sale_id' => $id + 1, 'customer_name' => $customer, 'customer_mail' => $id.'@example.com',
                'product_id' => 1, 'product_name' => 'Book', 'product_price' => $price,
                'sale_date' => '2024-01-02 03:04:05',
            ]);
        }

        $table = new SalesTable($this->database);
        $names = static fn (array $rows): array => array_column($rows, 'customer_name');

        self::assertSame(['a_b'], $names($table->filter(SalesFilterRequest::toCriteria(['customer' => 'a_']))));
        self::assertSame(['a%c'], $names($table->filter(SalesFilterRequest::toCriteria(['customer' => 'a%']))));
        // filter() has no ORDER BY: compare the rows as a set.
        self::assertEqualsCanonicalizing(
            ['axb', 'a%c'],
            $names($table->filter(SalesFilterRequest::toCriteria(['price_min' => '15', 'price_max' => '30'])))
        );
    }

    /**
     * @return list<mixed>
     */
    private function column(string $sql): array
    {
        $statement = $this->database->getConnection()->query($sql);
        self::assertNotFalse($statement);

        return array_values($statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    private static function env(string $key, string $default = ''): string
    {
        $value = getenv($key);

        return \is_string($value) && $value !== '' ? $value : $default;
    }
}
