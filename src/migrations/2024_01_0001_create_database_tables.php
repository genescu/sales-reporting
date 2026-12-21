<?php

declare(strict_types=1);

// Run from the project root: php src/migrations/2024_01_0001_create_database_tables.php
require_once __DIR__ . '/../../app.php';

use genescu\components\Database;
use genescu\components\managers\DatabaseManager;

try {
    (new DatabaseManager(Database::getInstance()))->createAll();
    echo "Database schema and tables created successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
