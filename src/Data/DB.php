<?php

namespace PXP\Data;

use Exception;
use PDO;
use PDOException;
use PXP\Ds\Vector;
use PXP\Lib\Log;

class DB
{
    /**
     * @var array<string, DB>
     */
    private static array $instances = [];

    private function __construct(private PDO $pdo) {}

    public static function init(?string $path = null): DB
    {
        $path ??= path('database/db.sqlite');

        if (isset(self::$instances[$path])) {
            return self::$instances[$path];
        }

        try {
            self::$instances[$path] = new DB(pdo: new PDO('sqlite:'.$path, options: [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]));
        } catch (PDOException $e) {
            Log::log($e->getMessage());

            throw $e;
        }

        return self::$instances[$path];
    }

    public static function reset(?string $path = null): void
    {
        if ($path === null) {
            self::$instances = [];

            return;
        }

        unset(self::$instances[$path]);
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * @param  array<string, string>  $columns
     */
    public function create(string $table, array $columns): void
    {
        $columns = [
            'id' => 'integer primary key',
            ...$columns,
            'created_at' => 'datetime',
            'modified_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];

        $db_columns = '';

        foreach ($columns as $name => $type) {
            $db_columns .= "$name $type";

            if (array_key_last($columns) !== $name) {
                $db_columns .= ', ';
            }
        }

        $sql = "create table if not exists $table ($db_columns);";

        $this->pdo->exec($sql);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(string $table, array $columns = ['*']): array
    {
        $columns_string = implode(', ', $columns);

        $stmt = $this->pdo->prepare("select $columns_string from $table where deleted_at is null;");
        $stmt->execute();

        return array_values($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function count(string $table): int
    {
        $stmt = $this->pdo->prepare("select count(*) as total from $table where deleted_at is null;");
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_COLUMN);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function trashedOnly(string $table): array
    {
        $stmt = $this->pdo->prepare("select * from $table where deleted_at is not null;");
        $stmt->execute();

        return array_values($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $table, string $column, mixed $value): ?array
    {
        $stmt = $this->pdo->prepare("select * from $table where $column = ? and deleted_at is null;");
        $stmt->execute([$value]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findAll(string $table, string $column, mixed $value): array
    {
        $stmt = $this->pdo->prepare("select * from $table where $column = ? and deleted_at is null;");
        $stmt->execute([$value]);

        return array_values($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public function insert(string $table, array $record): array
    {
        $record['created_at'] = date('Y-m-d H:i:s');
        $record['modified_at'] = date('Y-m-d H:i:s');

        $columns = o(...$record)
            ->keys()
            ->map(fn ($x) => '`'.str_replace('`', '``', (string) $x).'`')
            ->join(', ');

        $placeholders = o(...$record)
            ->keys()
            ->map(fn (int|string $key) => ":$key")
            ->join(', ');

        $sql = "insert into `$table` ($columns) values ($placeholders);";

        $this->pdo->prepare($sql)->execute($record)
            ?: error(Exception::class, 'creating record failed');

        $id = $record['id'] ?? $this->pdo->lastInsertId();

        return $this->find($table, 'id', $id)
            ?: error(Exception::class, 'Record not found after insert');
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    public function insertMany(string $table, array $records, bool $ignoreDuplicates = false): void
    {
        if (count($records) === 0) {
            return;
        }

        $now = date('Y-m-d H:i:s');

        foreach ($records as $key => $record) {
            $records[$key]['created_at'] = $now;
            $records[$key]['modified_at'] = $now;
        }

        $columns = o(...$records[0])
            ->keys()
            ->map(fn ($x) => '`'.str_replace('`', '``', (string) $x).'`')
            ->join(', ');

        $placeholderGroups = [];
        $params = [];

        foreach ($records as $rowIndex => $record) {
            $placeholders = o(...$record)
                ->keys()
                ->map(fn (int|string $key) => ":{$key}_{$rowIndex}")
                ->join(', ');

            $placeholderGroups[] = "($placeholders)";

            foreach ($record as $column => $value) {
                $params[":{$column}_{$rowIndex}"] = $value;
            }
        }

        $prefix = $ignoreDuplicates ? 'insert or ignore' : 'insert';
        $sql = $prefix." into `$table` ($columns) values ".implode(', ', $placeholderGroups);

        $this->pdo->prepare($sql)->execute($params)
            ?: error(Exception::class, 'creating record failed');
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public function update(string $table, array $record): array
    {
        $record['modified_at'] = date('Y-m-d H:i:s');

        if (! array_key_exists('id', $record)) {
            error(Exception::class, 'Cannot update record without id');
        }

        $id = $record['id'];
        unset($record['id']);

        $set = [];
        $values = [];

        foreach ($record as $key => $value) {
            $set[] = '`'.str_replace('`', '``', (string) $key).'` = ?';
            $values[] = $value;
        }

        $sql = "update `$table` set ".implode(', ', $set).' where `id` = ?;';
        $values[] = $id;

        $this->pdo->prepare($sql)->execute($values)
            ?: error(Exception::class, 'updating record failed');

        return $this->find($table, 'id', $id)
            ?: error(Exception::class, 'Record not found after update');
    }

    /**
     * @return Vector<array<string, mixed>>
     */
    public function columnInfos(string $table): Vector
    {
        $stmt = $this->pdo->query("pragma table_info(`$table`)")
            ?: error(Exception::class, "Failed to get column info for table: $table");

        return v(...$stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @return Vector<string>
     */
    public function columnNames(string $table): Vector
    {
        return $this->columnInfos($table)->map(fn (array $column) => $column['name']);
    }

    /**
     * @param  array<string, string>  $columns
     */
    public function addColumns(string $table, array $columns): void
    {
        $existing = $this->columnNames($table);

        foreach ($columns as $name => $type) {
            if (! $existing->includes($name)) {
                $this->pdo->exec("alter table `$table` add `$name` $type;");
            }
        }
    }

    public function delete(string $table, int $id): void
    {
        $this->pdo->prepare("update $table set deleted_at = ? where id = ?;")
            ->execute([date('Y-m-d H:i:s'), $id]);
    }

    public function restore(string $table, int $id): void
    {
        $this->pdo->prepare("update $table set deleted_at = NULL where id = ?;")
            ->execute([$id]);
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        $stmt = $this->pdo
            ->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name")
                ?: error(Exception::class, 'Failed to get table list');

        return array_values($stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @param  array<string|int, mixed>  $data
     * @return Vector<object>
     */
    public function select(string $sql, array $data = []): Vector
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);

        return v(...$stmt->fetchAll(PDO::FETCH_OBJ));
    }

    /**
     * @param  array<string|int, mixed>  $data
     */
    public function sql(string $sql, array $data = []): void
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);
    }
}
