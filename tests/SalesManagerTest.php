<?php

declare(strict_types=1);

namespace genescu\components\tests;

use genescu\components\exceptions\InvalidSalesDataException;
use genescu\components\managers\SalesManager;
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
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testImportsTheSampleFile(): void
    {
        $sales = json_decode((string) file_get_contents(self::SALES_JSON), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($sales);
        $expected = \count($sales);

        self::assertSame($expected, $this->importSampleSales());
        self::assertSame($expected, $this->countSales());
    }

    public function testEverySaleIsLinkedToOneCustomerPerMailAddress(): void
    {
        $this->importSampleSales();

        $statement = $this->database->getConnection()->query(
            'SELECT s.customer_id, s.customer_name, s.customer_mail, c.customer_name AS name, c.customer_mail AS mail
             FROM sale s LEFT JOIN customer c ON c.customer_id = s.customer_id'
        );
        self::assertNotFalse($statement);
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        self::assertNotEmpty($rows);

        $idByMail = [];

        foreach ($rows as $row) {
            self::assertIsArray($row);
            self::assertNotNull($row['customer_id'], 'sale without customer_id');
            self::assertSame($row['customer_mail'], $row['mail']);
            self::assertSame($row['customer_name'], $row['name']);
            self::assertIsString($row['customer_mail']);
            $idByMail[$row['customer_mail']] ??= $row['customer_id'];
            self::assertSame($idByMail[$row['customer_mail']], $row['customer_id'], 'one id per mail address');
        }

        $customers = $this->database->getConnection()->query('SELECT COUNT(*) FROM customer');
        self::assertNotFalse($customers);
        self::assertSame(\count($idByMail), (int) $customers->fetchColumn());
    }

    public function testMissingFileIsRejected(): void
    {
        $this->expectException(InvalidSalesDataException::class);
        (new SalesManager($this->database))->importSalesData($this->file.'.missing');
    }

    public function testJsonThatIsNotAListIsRejected(): void
    {
        file_put_contents($this->file, '{"sale_id": "1"}');
        $this->expectException(InvalidSalesDataException::class);
        $this->expectExceptionMessage('The JSON file must contain a list of sales.');
        (new SalesManager($this->database))->importSalesData($this->file);
    }

    public function testSaleThatIsNotAnObjectIsRejected(): void
    {
        file_put_contents($this->file, '[1]');
        $this->expectException(InvalidSalesDataException::class);
        $this->expectExceptionMessage('Sale #0 is not an object.');
        (new SalesManager($this->database))->importSalesData($this->file);
    }

    public function testInvalidJsonIsRejected(): void
    {
        file_put_contents($this->file, '[{"sale_id": ');
        $this->expectException(InvalidSalesDataException::class);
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
        } catch (InvalidSalesDataException $invalidSalesDataException) {
            self::assertStringContainsString($message, $invalidSalesDataException->getMessage());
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
        } catch (\PDOException $pdoException) {
            self::assertStringContainsString('UNIQUE', $pdoException->getMessage()); // duplicate primary key
        }

        self::assertSame(0, $this->countSales());
        self::assertFalse($this->database->getConnection()->inTransaction());
    }
}
