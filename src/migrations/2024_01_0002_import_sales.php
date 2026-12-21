<?php

declare(strict_types=1);

// Run from the project root: php src/migrations/2024_01_0002_import_sales.php
require_once __DIR__.'/../../app.php';

use genescu\components\Database;
use genescu\components\managers\SalesManager;

try {
    $count = (new SalesManager(Database::getInstance()))->importSalesData(__DIR__.'/../imports/sales.json');
    echo "Data imported successfully ({$count} sales).\n";
} catch (Throwable $throwable) {
    fwrite(STDERR, 'Error: '.$throwable->getMessage()."\n");

    exit(1);
}
