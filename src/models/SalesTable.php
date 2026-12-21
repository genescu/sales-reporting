<?php

declare(strict_types=1);

namespace genescu\components\models;

use genescu\components\Database;

final readonly class SalesTable
{
    private const string TABLE_NAME = 'sale';

    public function __construct(private Database $database)
    {
    }

    /**
     * @param array<string, array<string, scalar>> $criteria column => [operator => value]
     *
     * @return list<array<string, mixed>>
     */
    public function filter(array $criteria): array
    {
        return $this->database->filter(self::TABLE_NAME, $criteria);
    }
}
