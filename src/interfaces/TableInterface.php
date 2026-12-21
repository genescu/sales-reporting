<?php

declare(strict_types=1);

namespace genescu\components\interfaces;

interface TableInterface
{
    /**
     * @param array<string, scalar|null> $data
     */
    public function insert(array $data): void;

    /**
     * @param array<string, array<string, scalar>> $criteria
     * @return list<array<string, mixed>>
     */
    public function filter(array $criteria): array;
}
