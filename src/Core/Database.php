<?php
/**
 * Database Connection Class
 * 
 * PDO wrapper with helper methods
 */

namespace App\Core;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $instance = null;
    private static array $config = [];
    private static int $generation = 0;

    /**
     * Get database connection instance (Singleton)
     */
    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            self::connect();
        }
        return self::$instance;
    }

    /**
     * Override the singleton instance (for testing).
     */
    public static function setInstance(PDO $pdo): void
    {
        self::$instance = $pdo;
        self::$txDepth = 0;
        self::$generation++;
    }

    /**
     * Reset the singleton (for testing teardown).
     */
    public static function resetInstance(): void
    {
        self::$instance = null;
        self::$txDepth = 0;
        self::$generation++;
    }

    /** Monotonic connection generation so request caches never collide across resets. */
    public static function connectionGeneration(): int
    {
        return self::$generation;
    }

    /**
     * Get raw PDO instance (alias for getInstance)
     * Added for compatibility with tests
     */
    public static function getPdo(): PDO
    {
        return self::getInstance();
    }

    /**
     * Initialize database connection
     */
    private static function connect(): void
    {
        if (empty(self::$config)) {
            self::$config = require __DIR__ . '/../../config/database.php';
        }

        $dsn = sprintf(
            '%s:host=%s;port=%s;dbname=%s;charset=%s',
            self::$config['driver'],
            self::$config['host'],
            self::$config['port'],
            self::$config['database'],
            self::$config['charset']
        );

        try {
            self::$instance = new PDO(
                $dsn,
                self::$config['username'],
                self::$config['password'],
                self::$config['options']
            );
            self::$generation++;
            self::$txDepth = 0;
        } catch (PDOException $e) {
            throw new PDOException("Database connection failed: " . $e->getMessage());
        }
    }

    /**
     * Execute a query and return all results
     */
    public static function query(string $sql, array $params = []): array
    {
        $stmt = self::getInstance()->prepare($sql);
        
        // Validate parameters - ensure no nested arrays
        foreach ($params as $key => $value) {
            if (is_array($value)) {
                error_log("Warning: Nested array detected in Database::query() at parameter index {$key}");
                // Convert to JSON string or handle appropriately
                $params[$key] = json_encode($value);
            }
        }
        
        self::executeTyped($stmt, $params);
        return $stmt->fetchAll();
    }

    /**
     * Execute a query and return single result
     */
    public static function queryOne(string $sql, array $params = []): ?array
    {
        $stmt = self::getInstance()->prepare($sql);
        self::executeTyped($stmt, $params);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /** Bind with native prepares in mind: execute() binds every value as a string. */
    private static function executeTyped(\PDOStatement $stmt, array $params): void
    {
        $index = 0;
        foreach ($params as $key => $value) {
            $index++;
            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_bool($value) => PDO::PARAM_BOOL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            };
            $stmt->bindValue(is_int($key) ? $index : $key, $value, $type);
        }
        $stmt->execute();
    }

    /**
     * Execute an insert and return last insert ID
     */
    public static function insert(string $table, array $data): int
    {
        self::validateIdentifier($table);
        foreach (array_keys($data) as $column) {
            self::validateIdentifier($column);
        }

        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));

        $sql = "INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})";

        $stmt = self::getInstance()->prepare($sql);
        self::executeTyped($stmt, array_values($data));

        return (int) self::getInstance()->lastInsertId();
    }

    /**
     * Execute an update
     */
    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        self::validateIdentifier($table);
        foreach (array_keys($data) as $column) {
            self::validateIdentifier($column);
        }

        $sets = [];
        foreach (array_keys($data) as $column) {
            $sets[] = "{$column} = ?";
        }

        $sql = "UPDATE {$table} SET " . implode(', ', $sets) . " WHERE {$where}";

        $stmt = self::getInstance()->prepare($sql);
        self::executeTyped($stmt, array_merge(array_values($data), $whereParams));

        return $stmt->rowCount();
    }

    /**
     * Execute a delete
     */
    public static function delete(string $table, string $where, array $params = []): int
    {
        self::validateIdentifier($table);

        $sql = "DELETE FROM {$table} WHERE {$where}";

        $stmt = self::getInstance()->prepare($sql);
        self::executeTyped($stmt, $params);

        return $stmt->rowCount();
    }

    private static int $txDepth = 0;

    public static function inTransaction(): bool
    {
        return self::getInstance()->inTransaction();
    }

    /** Locking-read suffix: MySQL only, SQLite (the unit harness) rejects the syntax. */
    public static function forUpdate(): string
    {
        return self::getInstance()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    /**
     * Run $work in a transaction (a savepoint when nested), rolled back when it throws.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function transaction(callable $work): mixed
    {
        self::beginTransaction();
        try {
            $result = $work();
            self::commit();
            return $result;
        } catch (\Throwable $e) {
            self::rollback();
            throw $e;
        }
    }

    /**
     * Begin transaction (supports nesting via SAVEPOINT).
     */
    public static function beginTransaction(): void
    {
        $pdo = self::getInstance();
        if (!$pdo->inTransaction()) {
            self::$txDepth = 0;
            $pdo->beginTransaction();
            self::$txDepth = 1;
            return;
        }
        self::$txDepth++;
        $pdo->exec('SAVEPOINT sp_' . self::$txDepth);
    }

    /**
     * Commit transaction (only commits when outermost transaction closes).
     */
    public static function commit(): void
    {
        $pdo = self::getInstance();
        if (self::$txDepth > 0) {
            if (self::$txDepth > 1 && $pdo->inTransaction()) {
                $pdo->exec('RELEASE SAVEPOINT sp_' . self::$txDepth);
            }
            self::$txDepth--;
        }
        if (self::$txDepth === 0 && $pdo->inTransaction()) {
            $pdo->commit();
        }
    }

    /**
     * Get last insert ID
     */
    public static function lastInsertId(): int
    {
        return (int) self::getInstance()->lastInsertId();
    }

    /**
     * Rollback transaction (rolls back to savepoint when nested).
     */
    public static function rollback(): void
    {
        $pdo = self::getInstance();
        if (self::$txDepth > 0) {
            if (self::$txDepth > 1 && $pdo->inTransaction()) {
                $pdo->exec('ROLLBACK TO SAVEPOINT sp_' . self::$txDepth);
                $pdo->exec('RELEASE SAVEPOINT sp_' . self::$txDepth);
            }
            self::$txDepth--;
        }
        if (self::$txDepth === 0 && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    private static function validateIdentifier(string $name): void
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Invalid SQL identifier: {$name}");
        }
    }
}
