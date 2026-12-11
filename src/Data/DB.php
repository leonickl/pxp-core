<?php

namespace PXP\Data;

use Exception;
use InvalidArgumentException;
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

    private static function assertIdentifier(string $name): string
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Invalid SQL identifier '$name'");
        }

        return $name;
    }

    /**
     * @param list<string> $columns
     */
    private static function assertIdentifiers(array $columns): void
    {
        foreach ($columns as $column) {
            self::assertIdentifier($column);
        }
    }

    private static function quoteIdentifier(string $name): string
    {
        return '`'.str_replace('`', '``', self::assertIdentifier($name)).'`';
    }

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

        $table = self::quoteIdentifier($table);
        $db_columns = [];

        foreach ($columns as $name => $type) {
            $column = self::quoteIdentifier((string) $name);

            if (! preg_match('/^[A-Za-z ]+$/', $type)) {
                throw new \InvalidArgumentException("Invalid SQL column type '$type'");
            }

            $db_columns[] = "$column $type";
        }

        $sql = "create table $table (".implode(', ', $db_columns).") strict;";

        $this->pdo->exec($sql);
    }

    public function index(string $table, array $columns, bool $unique = false): void
    {
        $type = $unique ? 'unique index' : 'index';

        $name = self::quoteIdentifier(($unique ? 'unique_' : '').implode('_', [$table, ...$columns]));
        $quotedColumns = implode(', ', array_map(fn (string $column) => self::quoteIdentifier($column), $columns));
        $table = self::quoteIdentifier($table);

        $this->pdo->exec("create $type $name on $table($quotedColumns)");
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(string $table, array $columns = ['*']): array
    {
        $columns_string = $columns === ['*']
            ? '*'
            : implode(', ', array_map(fn (string $column) => self::quoteIdentifier($column), $columns));
        $table = self::quoteIdentifier($table);

        $stmt = $this->pdo->prepare("select $columns_string from $table where deleted_at is null;");
        $stmt->execute();

        return array_values($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function count(string $table): int
    {
        $table = self::quoteIdentifier($table);
        $stmt = $this->pdo->prepare("select count(*) as total from $table where deleted_at is null;");
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_COLUMN);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function trashedOnly(string $table): array
    {
        $table = self::quoteIdentifier($table);
        $stmt = $this->pdo->prepare("select * from $table where deleted_at is not null;");
        $stmt->execute();

        return array_values($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $table, string $column, mixed $value): ?array
    {
        $table = self::quoteIdentifier($table);
        $column = self::quoteIdentifier($column);
        $stmt = $this->pdo->prepare("select * from $table where $column = ? and deleted_at is null;");
        $stmt->execute([$value]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findAll(string $table, string $column, mixed $value): array
    {
        $table = self::quoteIdentifier($table);
        $column = self::quoteIdentifier($column);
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

        $table = self::quoteIdentifier($table);
        $sql = "insert into $table ($columns) values ($placeholders);";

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
        $table = self::quoteIdentifier($table);
        $sql = $prefix." into $table ($columns) values ".implode(', ', $placeholderGroups);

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

        $table = self::quoteIdentifier($table);
        $sql = "update $table set ".implode(', ', $set).' where `id` = ?;';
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
        $tableName = self::assertIdentifier($table);
        $stmt = $this->pdo->query("pragma table_info('$tableName')")
            ?: error(Exception::class, "Failed to get column info for table: $tableName");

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

        $tableQuoted = self::quoteIdentifier($table);

        foreach ($columns as $name => $type) {
            if (! $existing->includes($name)) {
                $column = self::quoteIdentifier((string) $name);

                if (! preg_match('/^[A-Za-z ]+$/', $type)) {
                    throw new \InvalidArgumentException("Invalid SQL column type '$type'");
                }

                $this->pdo->exec("alter table $tableQuoted add $column $type;");
            }
        }
    }

    public function delete(string $table, int $id): void
    {
        $table = self::quoteIdentifier($table);
        $this->pdo->prepare("update $table set deleted_at = ? where id = ?;")
            ->execute([date('Y-m-d H:i:s'), $id]);
    }

    public function restore(string $table, int $id): void
    {
        $table = self::quoteIdentifier($table);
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
