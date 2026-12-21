<?php

declare(strict_types=1);

$autoload = __DIR__.'/vendor/autoload.php';

if (!is_file($autoload)) {
    http_response_code(500);

    exit("Dependencies missing: run \"composer install\" in the project root.\n");
}

require_once $autoload;
require_once __DIR__.'/config.php';
