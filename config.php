<?php

declare(strict_types=1);

use genescu\components\Env;

/*
 * All settings come from environment variables. For local work they are read from
 * the untracked file .env (copy .env.example). Credentials never belong in this file.
 */
Env::load(__DIR__ . '/.env');

define('APP_DEBUG', Env::bool('APP_DEBUG'));

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}
