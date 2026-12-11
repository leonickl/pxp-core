<?php

namespace PXP\Data\Query;

use InvalidArgumentException;
use PXP\Data\DB;
use PXP\Data\Model;
use PXP\Ds\Vector;

readonly class Select
{
    public function __construct(
        private array $columns,
        private string $from = '',
        private array $joins = [],
        private array $filters = [],
        private array $orders = [],
        private ?int $limit = null,
        private ?int $offset = null,
        private bool $deleted = false,
    ) {}

    private static function assertIdentifier(string $name): string
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $name) && $name !== '*') {
            throw new InvalidArgumentException("Invalid SQL identifier '$name'");
        }

        return $name;
    }

    private static function assertOperator(string $operator): string
    {
        $operator = strtolower(trim($operator));

        if (! in_array($operator, ['=', '!=', '<>', '<', '>', '<=', '>=', 'like', 'not like', 'in', 'is null', 'is not null'], true)) {
            throw new InvalidArgumentException("Invalid SQL operator '$operator'");
        }

        return $operator;
    }

    private function params(): array
    {
        $params = [];

        foreach ($this as $key => $value) {
            $params[$key] = $value;
        }

        return $params;
    }

    private function with(mixed ...$params): self
    {
        return new self(...[...$this->params(), ...$params]);
    }

    /**
     * @param  class-string<Model>|string  $class
     */
    public function from(string $from = ''): self
    {
        if ($from !== '' && ! class_exists($from)) {
            self::assertIdentifier($from);
        }

        return $this->with(from: $from);
    }

    public function join(string $type, string $table, string $on, array $params = []): self
    {
        if (! in_array($type, ['inner', 'left', 'cross'])) {
            throw new InvalidArgumentException("Unexpected join type '$type'.");
        }

        self::assertIdentifier($table);

        return $this->with(joins: [
            ...$this->joins,
            o(type: $type, table: $table, on: $on, params: $params),
        ]);
    }

    public function where(string $column, string $operator, mixed $value, bool $or = false): self
    {
        self::assertIdentifier($column);
        $operator = self::assertOperator($operator);

        return $this->with(filters: [
            ...$this->filters,
            o(column: $column, operator: $operator, value: $value, or: $or),
        ]);
    }

    public function whereIs(string $column, mixed $value, bool $or = false): self
    {
        return $this->where($column, '=', $value, $or);
    }

    public function whereIn(string $column, array $values, bool $or = false): self
    {
        return $this->where($column, 'in', $values, $or);
    }

    public function whereNull(string $column, bool $or = false): self
    {
        return $this->where($column, 'is null', null, $or);
    }

    public function whereNotNull(string $column, bool $or = false): self
    {
        return $this->where($column, 'is not null', null, $or);
    }

    public function order(string $column, bool $desc = false): self
    {
        self::assertIdentifier($column);

        return $this->with(orders: [...$this->orders, o(by: $column, desc: $desc)]);
    }

    public function limit(int $limit, int $offset = 0): self
    {
        if ($limit < 0 || $offset < 0) {
            throw new InvalidArgumentException('Limit and offset must be non-negative');
        }

        return $this->with(limit: $limit, offset: $offset);
    }

    public function deleted(bool $deleted = true): self
    {
        return $this->with(deleted: $deleted);
    }

    private function buildColumns(): string
    {
        $columns = array_map(fn (string $column) => self::assertIdentifier($column), $this->columns);

        return implode(', ', $columns);
    }

    private function buildJoins(): object
    {
        $joins = [];
        $params = [];

        foreach ($this->joins as $join) {
            $joins[] = "$join->type join $join->table on $join->on";
            $params = [...$params, ...$join->params];
        }

        return o(
            sql: implode(' ', $joins),
            params: $params,
        )->toObject();
    }

    private function buildWhere(): object
    {
        $filters = [];
        $params = [];

        foreach ($this->filters as $filter) {
            $keyword = count($filters) === 0
                ? '' : ($filter->or ? 'or ' : 'and ');

            $value = $filter->value === null ? '' : ' ?';

            if ($filter->operator === 'in') {
                $placeholders = implode(', ', array_fill(0, count($filter->value), '?'));

                $filters[] = $keyword.$filter->column.' in ('.$placeholders.')';

                $params = [...$params, ...$filter->value];

                continue;
            }
             
            $filters[] = $keyword.$filter->column.' '.$filter->operator.$value;

            if ($filter->value !== null) {
                $params[] = $filter->value;
            }
        }

        return o(
            sql: implode(' ', $filters),
            params: $params,
        )->toObject();
    }

    private function buildOrder(): string
    {
        $orders = [];

        foreach ($this->orders as $order) {
            $keyword = count($orders) === 0
                ? 'order by ' : ', ';

            $direction = $order->desc ? ' desc' : ' asc';

            $orders[] = $keyword.$order->by.$direction;
        }

        return implode('', $orders);
    }

    private function buildLimit(): string
    {
        $sql = isset($this->limit) ? "limit $this->limit" : '';

        if (isset($this->offset) && $this->offset > 0) {
            $sql = "$sql offset $this->offset";
        }

        return $sql;
    }

    private function build(): object
    {
        $columns = $this->buildColumns();
        $from = class_exists($this->from) ? ($this->from)::table() : self::assertIdentifier($this->from);
        $joins = $this->buildJoins();

        $where = $this->buildWhere();
        $order = $this->buildOrder();
        $limit = $this->buildLimit();

        $sql = "select $columns from $from";

        if (strlen($joins->sql) > 0) {
            $sql = "$sql $joins->sql";
        }

        if ($this->deleted) {
            if (strlen($where->sql) > 0) {
                $sql = "$sql where $where->sql";
            }
        } else {
            if (strlen($where->sql) > 0) {
                $sql = "$sql where deleted_at is null and ($where->sql)";
            } else {
                $sql = "$sql where deleted_at is null";
            }
        }

        if (strlen($order) > 0) {
            $sql = "$sql $order";
        }

        if (strlen($limit) > 0) {
            $sql = "$sql $limit";
        }

        return o(sql: $sql, params: [...$joins->params, ...$where->params])
            ->toObject();
    }

    public function dd(): never
    {
        $built = $this->build();

        dd($built->sql, "\n", json_encode($built->params), "\n");
    }

    /**
     * @return Vector<object>
     */
    public function execute(): Vector
    {
        $built = $this->build();

        return DB::init()
            ->select($built->sql, $built->params);
    }

    public function get(): Vector
    {
        return ($this->from)::map($this->execute());
    }
}
