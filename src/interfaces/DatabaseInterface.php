<?php

declare(strict_types=1);

namespace genescu\components\interfaces;

interface DatabaseInterface
{
    public function connect(): void;
}
