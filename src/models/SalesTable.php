<?php

declare(strict_types=1);

namespace genescu\components\models;

use genescu\components\Database;

class SalesTable
{
    private const TABLE_NAME = 'sale';

    public function __construct(private readonly Database $database)
    {
        $this->database->useDatabase();
        $this->database->setTable(self::TABLE_NAME);
    }

    /**
     * @param array<string, array<string, scalar>> $criteria column => [operator => value]
     * @return list<array<string, mixed>>
     */
    public function filter(array $criteria): array
    {
        $this->database->setTable(self::TABLE_NAME); // the shared Database may have been pointed elsewhere

        return $this->database->filter($criteria);
    }
}
