<?php

declare(strict_types=1);

namespace genescu\components\tests;

use genescu\components\managers\SalesManager;
use InvalidArgumentException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class SalesManagerTest extends SqliteTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = (string) tempnam(sys_get_temp_dir(), 'sales');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testImportsTheSampleFile(): void
    {
        $expected = count(json_decode((string) file_get_contents(self::SALES_JSON), true));

        self::assertSame($expected, $this->importSampleSales());
        self::assertSame($expected, $this->countSales());
    }

    public function testMissingFileIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SalesManager($this->database))->importSalesData($this->file . '.missing');
    }

    public function testInvalidJsonIsRejected(): void
    {
        file_put_contents($this->file, '[{"sale_id": ');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Failed to decode JSON');
        (new SalesManager($this->database))->importSalesData($this->file);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidSales(): iterable
    {
        $valid = [
            'sale_id' => '1', 'customer_name' => 'A', 'customer_mail' => 'a@example.com', 'product_id' => 1,
            'product_name' => 'Book', 'product_price' => '9.99', 'sale_date' => '2024-01-02 03:04:05',
        ];
        $missing = $valid;
        unset($missing['customer_mail']);

        yield 'missing key' => [$missing, "Key 'customer_mail' is missing"];
        yield 'wrong type' => [['product_id' => '1'] + $valid, "Value of key 'product_id'"];
        yield 'price not numeric' => [['product_price' => 'free'] + $valid, "'product_price' must be a decimal"];
        yield 'bad date' => [['sale_date' => 'yesterday'] + $valid, "'sale_date' must look like"];
    }

    /**
     * @param array<string, mixed> $sale
     */
    #[DataProvider('invalidSales')]
    public function testInvalidSaleIsRejectedAndNothingIsImported(array $sale, string $message): void
    {
        file_put_contents($this->file, json_encode([$sale]));
        try {
            (new SalesManager($this->database))->importSalesData($this->file);
            self::fail('Expected an exception.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
        self::assertSame(0, $this->countSales());
    }

    public function testDatabaseErrorRollsBackTheWholeImport(): void
    {
        $sale = [
            'sale_id' => '7', 'customer_name' => 'A', 'customer_mail' => 'a@example.com', 'product_id' => 1,
            'product_name' => 'Book', 'product_price' => '9.99', 'sale_date' => '2024-01-02 03:04:05',
        ];
        file_put_contents($this->file, json_encode([$sale, ['customer_name' => 'B'] + $sale])); // same sale_id twice

        try {
            (new SalesManager($this->database))->importSalesData($this->file);
            self::fail('Expected a database error.');
        } catch (PDOException) {
            // expected: duplicate primary key
        }

        self::assertSame(0, $this->countSales());
        self::assertFalse($this->database->getConnection()->inTransaction());
    }
}
