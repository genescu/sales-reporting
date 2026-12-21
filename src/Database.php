<?php

declare(strict_types=1);

namespace genescu\components;

use genescu\components\exceptions\InvalidQueryException;
use genescu\components\exceptions\NotConnectedException;
use genescu\components\interfaces\DatabaseInterface;
use genescu\components\interfaces\TableInterface;
use PDO;

/**
 * PDO access for MySQL (the application) and SQLite (tests, local runs without MySQL).
 *
 * Every value goes through a prepared statement. Identifiers (database, table and column
 * names) cannot be bound, so they are checked against a strict pattern and quoted.
 */
final class Database implements DatabaseInterface, TableInterface
{
    /** Operators that filter() accepts; 'LIKE%' means "starts with". */
    public const array OPERATORS = ['=', '<', '>', '<=', '>=', 'LIKE%'];

    private static ?self $instance = null;

    private ?\PDO $connection = null;

    private bool $databaseSelected = false;

    public function __construct(private readonly DatabaseConfig $config)
    {
    }

    /**
     * Shared instance built from the environment (see config.php / .env).
     */
    public static function getInstance(): self
    {
        // Relative paths resolve against the project root, the folder above src/.
        return self::$instance ??= new self(DatabaseConfig::fromEnvironment(\dirname(__DIR__)));
    }

    public function getDriver(): string
    {
        return $this->config->driver;
    }

    public function connect(): void
    {
        if ($this->connection instanceof \PDO) {
            return;
        }

        $options = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ];

        if ($this->config->driver === DatabaseConfig::DRIVER_SQLITE) {
            $this->connection = new \PDO('sqlite:'.$this->config->database, null, null, $options);
            $this->connection->exec('PRAGMA foreign_keys = ON');
            $this->databaseSelected = true; // the file is the database

            return;
        }

        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $this->config->host, $this->config->port);
        $this->connection = new \PDO($dsn, $this->config->username, $this->config->password, $options);
    }

    public function useDatabase(): void
    {
        $this->connect();

        if ($this->databaseSelected) {
            return;
        }

        $this->getConnection()->exec('USE '.$this->quoteIdentifier($this->config->database));
        $this->databaseSelected = true;
    }

    public function getConnection(): \PDO
    {
        if (!$this->connection instanceof \PDO) {
            throw new NotConnectedException('Not connected: call connect() or useDatabase() first.');
        }

        return $this->connection;
    }

    public function createDatabase(): void
    {
        $this->connect();

        if ($this->config->driver === DatabaseConfig::DRIVER_SQLITE) {
            return; // SQLite creates the file on connect
        }

        $this->getConnection()->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS %s DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $this->quoteIdentifier($this->config->database)
        ));
    }

    public function beginTransaction(): void
    {
        $this->useDatabase();

        if (!$this->getConnection()->inTransaction()) {
            $this->getConnection()->beginTransaction();
        }
    }

    public function commit(): void
    {
        $this->useDatabase();

        if ($this->getConnection()->inTransaction()) {
            $this->getConnection()->commit();
        }
    }

    public function rollBack(): void
    {
        $this->useDatabase();

        if ($this->getConnection()->inTransaction()) {
            $this->getConnection()->rollBack();
        }
    }

    /**
     * @param array<string, scalar|null> $data column => value
     */
    public function insert(string $table, array $data): void
    {
        if ($data === []) {
            throw new InvalidQueryException('Nothing to insert.');
        }

        $quotedTable = $this->quoteIdentifier($table);
        $columns = array_map($this->quoteIdentifier(...), array_keys($data));
        $this->useDatabase();
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $quotedTable,
            implode(', ', $columns),
            implode(', ', array_fill(0, count($data), '?'))
        );

        $this->getConnection()->prepare($sql)->execute(array_values($data));
    }

    /**
     * @param array<array-key, array<array-key, scalar>> $criteria column => [operator => value]
     *
     * @return list<array<string, mixed>> matching rows; no criteria returns no rows
     */
    public function filter(string $table, array $criteria): array
    {
        $quotedTable = $this->quoteIdentifier($table);
        $conditions = [];
        $values = [];

        foreach ($criteria as $column => $columnConditions) {
            $quotedColumn = $this->quoteIdentifier((string) $column);

            foreach ($columnConditions as $operator => $value) {
                [$conditions[], $values[]] = $this->condition($quotedColumn, (string) $operator, $value);
            }
        }

        if ($conditions === []) {
            return [];
        }

        $this->useDatabase();
        $sql = sprintf('SELECT * FROM %s WHERE %s', $quotedTable, implode(' AND ', $conditions));
        $statement = $this->getConnection()->prepare($sql);
        $statement->execute($values);

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * One WHERE condition and the value bound to its placeholder.
     *
     * @return array{string, scalar}
     */
    private function condition(string $quotedColumn, string $operator, bool|float|int|string $value): array
    {
        if (!\in_array($operator, self::OPERATORS, true)) {
            throw new InvalidQueryException(sprintf('Operator "%s" is not allowed.', $operator));
        }

        if ($operator === 'LIKE%') {
            // "starts with": the user's % and _ are literal characters, not wildcards
            return [$quotedColumn." LIKE ? ESCAPE '!'", strtr((string) $value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%'];
        }

        return [\sprintf('%s %s ?', $quotedColumn, $operator), $value];
    }

    /**
     * Identifiers cannot be bound: they must match a strict pattern, then backticks quote them
     * (identifier quotes in MySQL and SQLite).
     */
    private function quoteIdentifier(string $name): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $name) !== 1) {
            throw new InvalidQueryException(sprintf('Invalid identifier "%s".', $name));
        }

        return '`'.$name.'`';
    }
}
