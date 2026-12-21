<?php

declare(strict_types=1);

namespace genescu\components;

use genescu\components\interfaces\DatabaseInterface;
use genescu\components\interfaces\TableInterface;
use InvalidArgumentException;
use LogicException;
use PDO;

/**
 * PDO access for MySQL (the application) and SQLite (tests, local runs without MySQL).
 *
 * Every value goes through a prepared statement. Identifiers (database, table and column
 * names) cannot be bound, so they are checked against a strict pattern and quoted.
 */
class Database implements DatabaseInterface, TableInterface
{
    /** Operators that filter() accepts; 'LIKE%' means "starts with". */
    public const OPERATORS = ['=', '<', '>', '<=', '>=', 'LIKE%'];

    private static ?self $instance = null;

    private ?PDO $connection = null;
    private bool $databaseSelected = false;
    private ?string $table = null;

    public function __construct(private readonly DatabaseConfig $config)
    {
    }

    /**
     * Shared instance built from the environment (see config.php / .env).
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__);
            self::$instance = new self(DatabaseConfig::fromEnvironment($root));
        }

        return self::$instance;
    }

    public function getDriver(): string
    {
        return $this->config->driver;
    }

    public function connect(): void
    {
        if ($this->connection !== null) {
            return;
        }

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        if ($this->config->driver === DatabaseConfig::DRIVER_SQLITE) {
            $this->connection = new PDO('sqlite:' . $this->config->database, null, null, $options);
            $this->connection->exec('PRAGMA foreign_keys = ON');
            $this->databaseSelected = true; // the file is the database

            return;
        }

        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $this->config->host, $this->config->port);
        $this->connection = new PDO($dsn, $this->config->username, $this->config->password, $options);
    }

    public function useDatabase(): void
    {
        $this->connect();
        if ($this->databaseSelected) {
            return;
        }

        $this->getConnection()->exec('USE ' . self::quoteIdentifier($this->config->database));
        $this->databaseSelected = true;
    }

    public function getConnection(): PDO
    {
        if ($this->connection === null) {
            throw new LogicException('Not connected: call connect() or useDatabase() first.');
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
            self::quoteIdentifier($this->config->database)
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

    public function getTable(): ?string
    {
        return $this->table;
    }

    public function setTable(string $table): void
    {
        self::assertIdentifier($table);
        $this->table = $table;
    }

    /**
     * @param array<string, scalar|null> $data column => value
     */
    public function insert(array $data): void
    {
        if ($data === []) {
            throw new InvalidArgumentException('Nothing to insert.');
        }
        $this->useDatabase();

        $columns = array_map(self::quoteIdentifier(...), array_keys($data));
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            self::quoteIdentifier($this->requireTable()),
            implode(', ', $columns),
            implode(', ', array_fill(0, count($data), '?'))
        );

        $this->getConnection()->prepare($sql)->execute(array_values($data));
    }

    /**
     * @param array<string, array<string, scalar>> $criteria column => [operator => value]
     * @return list<array<string, mixed>> matching rows; no criteria returns no rows
     */
    public function filter(array $criteria): array
    {
        $conditions = [];
        $values = [];
        foreach ($criteria as $column => $columnConditions) {
            $quotedColumn = self::quoteIdentifier((string) $column);
            foreach ($columnConditions as $operator => $value) {
                if (!in_array($operator, self::OPERATORS, true)) {
                    throw new InvalidArgumentException(sprintf('Operator "%s" is not allowed.', $operator));
                }
                if ($operator === 'LIKE%') {
                    // "starts with": the user's % and _ are literal characters, not wildcards
                    $conditions[] = "{$quotedColumn} LIKE ? ESCAPE '!'";
                    $values[] = strtr((string) $value, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                } else {
                    $conditions[] = "{$quotedColumn} {$operator} ?";
                    $values[] = $value;
                }
            }
        }
        if ($conditions === []) {
            return [];
        }

        $this->useDatabase();
        $sql = sprintf(
            'SELECT * FROM %s WHERE %s',
            self::quoteIdentifier($this->requireTable()),
            implode(' AND ', $conditions)
        );
        $statement = $this->getConnection()->prepare($sql);
        $statement->execute($values);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function requireTable(): string
    {
        if ($this->table === null) {
            throw new LogicException('No table selected: call setTable() first.');
        }

        return $this->table;
    }

    private static function assertIdentifier(string $name): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid identifier "%s".', $name));
        }
    }

    /**
     * Backticks work as identifier quotes in MySQL and SQLite.
     */
    private static function quoteIdentifier(string $name): string
    {
        self::assertIdentifier($name);

        return '`' . $name . '`';
    }
}
