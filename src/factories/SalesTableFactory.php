<?php

declare(strict_types=1);

namespace genescu\components\factories;

use genescu\components\Database;
use genescu\components\models\SalesTable;

final class SalesTableFactory
{
    private static ?self $instance = null;

    private readonly SalesTable $salesTable;

    private function __construct()
    {
        $this->salesTable = new SalesTable(Database::getInstance());
    }

    public static function getInstance(): self
    {
        return self::$instance ??= new self();
    }

    public function getSalesTable(): SalesTable
    {
        return $this->salesTable;
    }
}
