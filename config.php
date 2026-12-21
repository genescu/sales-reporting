<?php

declare(strict_types=1);

use genescu\components\Env;

/*
 * All settings come from environment variables. For local work they are read from
 * the untracked file .env (copy .env.example). Credentials never belong in this file.
 *
 * Error display is a PHP setting, not an application one: production keeps php.ini's
 * display_errors=Off and log_errors=On; serve.sh turns the display on for local work.
 */
Env::load(__DIR__.'/.env');

error_reporting(E_ALL);
