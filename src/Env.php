<?php

declare(strict_types=1);

namespace genescu\components;

use genescu\components\exceptions\EnvironmentException;

/**
 * Minimal reader for a dotenv file (KEY=VALUE lines) and for environment variables.
 *
 * Values already present in the real environment win over the file, so a server
 * can set them without a .env file. Values from the file go to $_ENV only: the
 * process environment (putenv) is never changed. Error messages name keys only,
 * never values.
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
            throw new EnvironmentException(\sprintf('Cannot read environment file %s.', basename($path)));
        }

        foreach ($lines as $number => $line) {
            $setting = self::parseLine($line, $number + 1, basename($path));

            if ($setting === null) {
                continue;
            }

            [$key, $value] = $setting;

            if (self::get($key) === null) {
                $_ENV[$key] = $value; // the real environment wins
            }
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (\array_key_exists($key, $_ENV)) {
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
            throw new EnvironmentException(\sprintf('Missing setting %s. Copy .env.example to .env and fill it in, or set it in the environment.', $key));
        }

        return $value;
    }

    /**
     * One line of the file as [key, value], or null for a blank line or a comment.
     *
     * @return array{string, string}|null
     */
    private static function parseLine(string $line, int $number, string $file): ?array
    {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            return null;
        }

        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }

        $separator = strpos($line, '=');

        if ($separator === false) {
            throw new EnvironmentException(\sprintf('Invalid line %d in %s: expected KEY=VALUE.', $number, $file));
        }

        $key = trim(substr($line, 0, $separator));

        if (preg_match('/^[A-Z_][A-Z0-9_]*$/i', $key) !== 1) {
            throw new EnvironmentException(\sprintf('Invalid key on line %d in %s.', $number, $file));
        }

        return [$key, self::unquote(trim(substr($line, $separator + 1)))];
    }

    private static function unquote(string $value): string
    {
        $length = \strlen($value);

        if ($length >= 2) {
            $first = $value[0];

            if (($first === '"' || $first === "'") && $value[$length - 1] === $first) {
                return substr($value, 1, -1);
            }
        }

        return $value;
    }
}
