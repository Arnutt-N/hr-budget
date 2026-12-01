<?php
namespace App\Core;

/**
 * Simple Query Builder to support chained where/orderBy/get calls
 */
class SimpleQueryBuilder
{
    protected string $table;
    protected array $conditions = [];
    protected array $params = [];
    /** @var list<string> */
    protected array $orderBy = [];
    protected array $select = ['*'];

    public function __construct(string $table)
    {
        $this->table = $table;
    }

    public function select(array $columns): self
    {
        foreach ($columns as $column) {
            if ($column !== '*') {
                $this->validateIdentifier((string) $column);
            }
        }
        $this->select = $columns;
        return $this;
    }

    public function where(string $column, $value): self
    {
        $this->validateIdentifier($column);
        $this->conditions[] = "$column = ?";
        $this->params[] = $value;
        return $this;
    }

    public function whereNull(string $column): self
    {
        $this->validateIdentifier($column);
        $this->conditions[] = "$column IS NULL";
        return $this;
    }

    public function whereNotNull(string $column): self
    {
        $this->validateIdentifier($column);
        $this->conditions[] = "$column IS NOT NULL";
        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $this->validateIdentifier($column);
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        // Accumulate — a second orderBy() is a tie-breaker, not a replacement.
        $this->orderBy[] = "$column $direction";
        return $this;
    }

    /** Column names are interpolated into SQL verbatim — reject anything that is not [A-Za-z0-9_]. */
    private function validateIdentifier(string $column): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
            throw new \InvalidArgumentException("Invalid column name: {$column}");
        }
    }
    
    public function get(): array
    {
        $cols = implode(', ', $this->select);
        $sql = "SELECT $cols FROM {$this->table}";

        if (!empty($this->conditions)) {
            $sql .= " WHERE " . implode(' AND ', $this->conditions);
        }

        if ($this->orderBy !== []) {
            $sql .= ' ORDER BY ' . implode(', ', $this->orderBy);
        }

        return Database::query($sql, $this->params);
    }

    public function first(): ?array
    {
        // LIMIT 1 — do not stream the whole result set into PHP just to take
        // its first row.
        $cols = implode(', ', $this->select);
        $sql = "SELECT $cols FROM {$this->table}";

        if (!empty($this->conditions)) {
            $sql .= " WHERE " . implode(' AND ', $this->conditions);
        }

        if ($this->orderBy !== []) {
            $sql .= ' ORDER BY ' . implode(', ', $this->orderBy);
        }

        $sql .= ' LIMIT 1';

        $rows = Database::query($sql, $this->params);

        return $rows[0] ?? null;
    }
}
