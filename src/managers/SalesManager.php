<?php

declare(strict_types=1);

namespace genescu\components\managers;

use genescu\components\Database;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * Imports sales from a JSON file into the sale table in one transaction (all or nothing).
 */
final class SalesManager
{
    /** Expected keys and their JSON value types. */
    private const EXPECTED_KEYS = [
        'sale_id' => 'string',
        'customer_name' => 'string',
        'customer_mail' => 'string',
        'product_id' => 'integer',
        'product_name' => 'string',
        'product_price' => 'string', // decimal as string, e.g. "49.99"
        'sale_date' => 'string',     // "YYYY-MM-DD HH:MM:SS"
    ];

    private const TABLE = 'sale';

    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @return int number of imported sales
     * @throws InvalidArgumentException when the file is missing or its content is invalid (nothing imported)
     * @throws Throwable database errors, after the transaction was rolled back
     */
    public function importSalesData(string $jsonFile): int
    {
        if (!is_file($jsonFile)) {
            throw new InvalidArgumentException(sprintf('%s not found', $jsonFile));
        }

        try {
            $sales = json_decode((string) file_get_contents($jsonFile), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Failed to decode JSON: ' . $e->getMessage(), 0, $e);
        }
        if (!is_array($sales) || !array_is_list($sales)) {
            throw new InvalidArgumentException('The JSON file must contain a list of sales.');
        }

        foreach ($sales as $index => $sale) {
            if (!is_array($sale)) {
                throw new InvalidArgumentException(sprintf('Sale #%d is not an object.', $index));
            }
            $this->validateSaleItem($sale);
        }

        $this->database->setTable(self::TABLE);
        $this->database->beginTransaction();
        try {
            foreach ($sales as $sale) {
                $this->database->insert(array_intersect_key($sale, self::EXPECTED_KEYS));
            }
            $this->database->commit();
        } catch (Throwable $e) {
            $this->database->rollBack();
            throw $e;
        }

        return count($sales);
    }

    /**
     * @param array<mixed> $sale
     */
    private function validateSaleItem(array $sale): void
    {
        foreach (self::EXPECTED_KEYS as $key => $expectedType) {
            if (!array_key_exists($key, $sale)) {
                throw new InvalidArgumentException("Key '$key' is missing in the JSON data.");
            }
            $actualType = gettype($sale[$key]);
            if ($actualType !== $expectedType) {
                throw new InvalidArgumentException(
                    "Value of key '$key' is expected to be of type '$expectedType', '$actualType' given."
                );
            }
        }

        if (!is_numeric($sale['product_price'])) {
            throw new InvalidArgumentException("Value of key 'product_price' must be a decimal number.");
        }
        if (\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $sale['sale_date']) === false) {
            throw new InvalidArgumentException("Value of key 'sale_date' must look like 'YYYY-MM-DD HH:MM:SS'.");
        }
    }
}
