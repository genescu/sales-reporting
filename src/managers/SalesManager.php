<?php

declare(strict_types=1);

namespace genescu\components\managers;

use genescu\components\Database;
use genescu\components\exceptions\InvalidSalesDataException;

/**
 * Imports sales from a JSON file into the sale table in one transaction (all or nothing).
 *
 * The JSON has no customer id: each sale is linked to the customer row with the same mail
 * address, which is created on first use.
 */
final readonly class SalesManager
{
    /** Expected keys and their JSON value types. */
    private const array EXPECTED_KEYS = [
        'sale_id' => 'string',
        'customer_name' => 'string',
        'customer_mail' => 'string',
        'product_id' => 'integer',
        'product_name' => 'string',
        'product_price' => 'string', // decimal as string, e.g. "49.99"
        'sale_date' => 'string',     // "YYYY-MM-DD HH:MM:SS"
    ];

    private const string TABLE = 'sale';

    private const string CUSTOMER_TABLE = 'customer';

    public function __construct(private Database $database)
    {
    }

    /**
     * Throws InvalidSalesDataException when the file is missing or its content is invalid (nothing
     * imported), and rethrows database errors after the transaction was rolled back.
     *
     * @return int number of imported sales
     *
     * @throws \Throwable
     */
    public function importSalesData(string $jsonFile): int
    {
        if (!is_file($jsonFile)) {
            throw new InvalidSalesDataException(sprintf('%s not found', $jsonFile));
        }

        try {
            $sales = json_decode((string) file_get_contents($jsonFile), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $jsonException) {
            throw new InvalidSalesDataException('Failed to decode JSON: '.$jsonException->getMessage(), 0, $jsonException);
        }

        if (!is_array($sales) || !array_is_list($sales)) {
            throw new InvalidSalesDataException('The JSON file must contain a list of sales.');
        }

        foreach ($sales as $index => $sale) {
            if (!is_array($sale)) {
                throw new InvalidSalesDataException(sprintf('Sale #%d is not an object.', $index));
            }

            $this->validateSaleItem($sale);
        }

        $this->database->beginTransaction();

        try {
            foreach ($sales as $sale) {
                $row = array_intersect_key($sale, self::EXPECTED_KEYS);
                $row['customer_id'] = $this->customerId($sale['customer_name'], $sale['customer_mail']);
                $this->database->insert(self::TABLE, $row);
            }

            $this->database->commit();
        } catch (\Throwable $throwable) {
            $this->database->rollBack();

            throw $throwable;
        }

        return count($sales);
    }

    /**
     * The id of the customer with this mail address; the customer is created when missing.
     */
    private function customerId(string $name, string $mail): int
    {
        $existing = $this->database->filter(self::CUSTOMER_TABLE, ['customer_mail' => ['=' => $mail]]);

        if ($existing !== []) {
            return (int) $existing[0]['customer_id'];
        }

        $this->database->insert(self::CUSTOMER_TABLE, ['customer_name' => $name, 'customer_mail' => $mail]);

        return (int) $this->database->getConnection()->lastInsertId();
    }

    /**
     * @param array<mixed> $sale
     */
    private function validateSaleItem(array $sale): void
    {
        foreach (self::EXPECTED_KEYS as $key => $expectedType) {
            if (!array_key_exists($key, $sale)) {
                throw new InvalidSalesDataException("Key '$key' is missing in the JSON data.");
            }

            $actualType = gettype($sale[$key]);

            if ($actualType !== $expectedType) {
                throw new InvalidSalesDataException("Value of key '$key' is expected to be of type '$expectedType', '$actualType' given.");
            }
        }

        if (!is_numeric($sale['product_price'])) {
            throw new InvalidSalesDataException("Value of key 'product_price' must be a decimal number.");
        }

        if (\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $sale['sale_date']) === false) {
            throw new InvalidSalesDataException("Value of key 'sale_date' must look like 'YYYY-MM-DD HH:MM:SS'.");
        }
    }
}
