<?php

declare(strict_types=1);

namespace genescu\components\interfaces;

interface TableInterface
{
    /**
     * @param array<string, scalar|null> $data column => value
     */
    public function insert(string $table, array $data): void;

    /**
     * @param array<array-key, array<array-key, scalar>> $criteria column => [operator => value]
     *
     * @return list<array<string, mixed>>
     */
    public function filter(string $table, array $criteria): array;
}
