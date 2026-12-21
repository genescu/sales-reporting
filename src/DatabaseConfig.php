<?php

declare(strict_types=1);

namespace genescu\components;

use InvalidArgumentException;

/**
 * Connection settings, read from environment variables (see .env.example).
 */
final class DatabaseConfig
{
    public const DRIVER_MYSQL = 'mysql';
    public const DRIVER_SQLITE = 'sqlite';

    public function __construct(
        public readonly string $driver,
        public readonly string $database,
        public readonly string $host = '',
        public readonly int $port = 3306,
        public readonly string $username = '',
        #[\SensitiveParameter]
        public readonly string $password = '',
    ) {
        if (!in_array($driver, [self::DRIVER_MYSQL, self::DRIVER_SQLITE], true)) {
            throw new InvalidArgumentException('DB_DRIVER must be "mysql" or "sqlite".');
        }
        if ($driver === self::DRIVER_MYSQL && preg_match('/^[A-Za-z0-9_]+$/', $database) !== 1) {
            throw new InvalidArgumentException('DB_NAME may contain only letters, digits and underscores.');
        }
        if ($driver === self::DRIVER_SQLITE && $database === '') {
            throw new InvalidArgumentException('DB_SQLITE_PATH must not be empty.');
        }
    }

    public static function sqlite(string $path): self
    {
        return new self(self::DRIVER_SQLITE, $path);
    }

    public static function fromEnvironment(string $projectRoot): self
    {
        $driver = Env::get('DB_DRIVER', self::DRIVER_MYSQL) ?: self::DRIVER_MYSQL;

        if ($driver === self::DRIVER_SQLITE) {
            $path = Env::required('DB_SQLITE_PATH');
            if ($path !== ':memory:' && !str_starts_with($path, '/')) {
                $path = rtrim($projectRoot, '/') . '/' . $path;
            }

            return self::sqlite($path);
        }

        $port = Env::get('DB_PORT', '3306') ?: '3306';
        if (!ctype_digit($port)) {
            throw new InvalidArgumentException('DB_PORT must be a number.');
        }

        return new self(
            $driver,
            Env::required('DB_NAME'),
            Env::required('DB_HOST'),
            (int) $port,
            Env::required('DB_USER'),
            Env::get('DB_PASS', '') ?? '',
        );
    }

    public function __debugInfo(): array
    {
        return [
            'driver' => $this->driver,
            'database' => $this->database,
            'host' => $this->host,
            'port' => $this->port,
            'username' => $this->username,
            'password' => $this->password === '' ? '' : '***',
        ];
    }
}
