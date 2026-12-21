<?php

declare(strict_types=1);

namespace genescu\components;

use RuntimeException;

/**
 * Minimal reader for a dotenv file (KEY=VALUE lines) and for environment variables.
 *
 * Values already present in the real environment win over the file, so a server
 * can set them without a .env file. Error messages name keys only, never values.
 */
final class Env
{
    public static function load(string $path): void
    {
        if (!is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new RuntimeException(sprintf('Cannot read environment file %s.', basename($path)));
        }

        foreach ($lines as $number => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $separator = strpos($line, '=');
            if ($separator === false) {
                throw new RuntimeException(sprintf('Invalid line %d in %s: expected KEY=VALUE.', $number + 1, basename($path)));
            }

            $key = trim(substr($line, 0, $separator));
            if (preg_match('/^[A-Z_][A-Z0-9_]*$/i', $key) !== 1) {
                throw new RuntimeException(sprintf('Invalid key on line %d in %s.', $number + 1, basename($path)));
            }

            $value = self::unquote(trim(substr($line, $separator + 1)));

            if (self::get($key) !== null) {
                continue; // the real environment wins
            }

            $_ENV[$key] = $value;
            putenv($key . '=' . $value);
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, $_ENV)) {
            return (string) $_ENV[$key];
        }

        $value = getenv($key);

        return $value === false ? $default : $value;
    }

    /**
     * Returns a non-empty value or throws an error that names the key (never a value).
     */
    public static function required(string $key): string
    {
        $value = self::get($key);
        if ($value === null || $value === '') {
            throw new RuntimeException(sprintf(
                'Missing setting %s. Copy .env.example to .env and fill it in, or set it in the environment.',
                $key
            ));
        }

        return $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key);
        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    private static function unquote(string $value): string
    {
        $length = strlen($value);
        if ($length >= 2) {
            $first = $value[0];
            if (($first === '"' || $first === "'") && $value[$length - 1] === $first) {
                return substr($value, 1, -1);
            }
        }

        return $value;
    }
}
