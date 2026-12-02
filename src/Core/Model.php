<?php
namespace App\Core;

/**
 * @phpstan-consistent-constructor
 */
class Model
{
    protected $table;
    protected $fillable = [];

    /**
     * Get table name from the instance $table property
     */
    public static function getTableName(): string
    {
        $instance = new static();
        if (isset($instance->table)) {
            return $instance->table;
        }

        // Fallback: use class name pluralized (simple convention)
        $className = basename(str_replace('\\', '/', static::class));
        return strtolower($className) . 's';
    }

    public function __construct() {}

    public static function all(array $columns = ['*']): array
    {
        if ($columns === []) {
            $columns = ['*'];
        }
        $table = static::getTableName();
        $safe = array_map(static function (string $column): string {
            if ($column !== '*' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
                throw new \InvalidArgumentException("Invalid column name: {$column}");
            }
            return $column;
        }, $columns);
        $cols = implode(', ', $safe);
        return Database::query("SELECT $cols FROM $table");
    }

    public static function find($id)
    {
        $table = static::getTableName();
        $result = Database::queryOne("SELECT * FROM $table WHERE id = ?", [$id]);
        return $result;
    }

    public static function where(string $column, $value): SimpleQueryBuilder
    {
        $table = static::getTableName();
        $builder = new SimpleQueryBuilder($table);
        return $builder->where($column, $value);
    }
    
    public static function create(array $data)
    {
        $table = static::getTableName();
        $validData = [];

        $instance = new static();
        if (!empty($instance->fillable)) {
             foreach ($data as $key => $val) {
                 if (in_array($key, $instance->fillable)) {
                     $validData[$key] = $val;
                 }
             }
        } else {
            $validData = $data;
        }

        if (empty($validData)) {
            return false;
        }

        return Database::insert($table, $validData);
    }
    
    public static function update($id, array $data)
    {
        $table = static::getTableName();
        $instance = new static();
        if (!empty($instance->fillable)) {
            $validData = array_intersect_key($data, array_flip($instance->fillable));
        } else {
            $validData = $data;
        }
        if ($validData === []) {
            return 0;
        }
        return Database::update($table, $validData, 'id = ?', [$id]);
    }
    
    public static function destroy($id)
    {
        $table = static::getTableName();
        return Database::delete($table, 'id = ?', [$id]);
    }
}
