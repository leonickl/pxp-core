<?php

namespace PXP\Data\Validate;

use Closure;
use Exception;
use PXP\Exceptions\ValidationException;

/**
 * @method self string()
 * @method self int()
 * @method self float()
 * @method self array()
 * @method self nullable()
 * @method self min(int $min = 1)
 * @method self max(int $max = 100)
 * @method self in(mixed ...$list)
 * @method self email()
 */
class Validator
{
    private ?string $type = null;

    private bool $nullable = false;

    /**
     * @var list<Guard>
     */
    private array $guards = [];

    /**
     * @var list<Closure(): mixed>
     */
    private array $mutators = [];

    /**
     * @var list<ValidationException>|null
     */
    private ?array $errors = null;

    public function __construct(private mixed $var, private string $name) {}

    /**
     * @param  list<mixed>  $args
     */
    public function __call(string $method, array $args): self
    {
        if (in_array($method, ['string', 'int', 'float', 'array', 'enum'])) {
            $this->type = $method;

            if ($this->type === 'string') {
                $this->guards[] = new Guard(
                    fn () => $this->var === null || is_string($this->var),
                    fn () => "$this->name must be of type $this->type",
                );
            }

            if ($method === 'int') {
                $this->guards[] = new Guard(
                    fn () => $this->var === null || is_numeric($this->var),
                    fn () => "$this->name must be numeric",
                );

                $this->mutators[] = fn () => is_int($this->var) ? $this->var : (int) $this->var;
            }

            if ($method === 'float') {
                $this->guards[] = new Guard(
                    fn () => $this->var === null || is_numeric($this->var),
                    fn () => "$this->name must be numeric",
                );

                $this->mutators[] = fn () => is_float($this->var) ? $this->var : (float) $this->var;
            }

            if ($this->type === 'array') {
                $this->guards[] = new Guard(
                    fn () => $this->var === null || is_array($this->var),
                    fn () => "$this->name must be of type $this->type",
                );
            }

            if ($method === 'enum') {
                $enum = $args[0] ?? null;
                if (! is_string($enum) || ! enum_exists($enum)) {
                    throw new Exception('pass a valid enum to the validator');
                }

                $this->guards[] = new Guard(
                    fn () => $this->var === null
                        || $this->var instanceof $enum
                        || (is_subclass_of($enum, \BackedEnum::class) && (is_int($this->var) || is_string($this->var)) && $enum::tryFrom($this->var) !== null),
                    fn () => "$this->name must be a valid case of ".$enum,
                );

                $this->mutators[] = function () use ($enum) {
                    if ($this->var instanceof $enum) {
                        return $this->var;
                    }

                    if (is_subclass_of($enum, \BackedEnum::class) && (is_int($this->var) || is_string($this->var))) {
                        return $enum::tryFrom($this->var);
                    }

                    return $this->var;
                };
            }

            return $this;
        }

        if (! isset($this->type)) {
            throw new Exception('set a type first (string|int|float|array|enum)');
        }

        if ($method === 'nullable') {
            $this->nullable = true;

            return $this;
        }

        if ($method === 'default') {
            $this->mutators = [
                fn () => $this->var === null ? ($args[0] ?? null) : $this->var,
                ...$this->mutators,
            ];

            return $this;
        }

        if ($method === 'min') {
            $min = $args[0] ?? 1;

            if ($this->type === 'string') {
                $len = mb_strlen($this->var);

                $this->guards[] = new Guard(
                    fn () => $len >= $min,
                    fn () => "$this->name must be at least $min characters long, only $len given",
                );

                return $this;
            }

            if ($this->type === 'int' || $this->type === 'float') {
                $this->guards[] = new Guard(
                    fn () => $this->var >= $min,
                    fn () => "$this->name must be at least $min, $this->var given",
                );

                return $this;
            }

            throw new Exception("'min' can only be used for string|int|float");
        }

        if ($method === 'max') {
            $max = $args[0] ?? 100;

            if ($this->type === 'string') {
                $len = mb_strlen($this->var);

                $this->guards[] = new Guard(
                    fn () => $len <= $max,
                    fn () => "$this->name must be at most $max characters long, $len given",
                );

                return $this;
            }

            if ($this->type === 'int' || $this->type === 'float') {
                $this->guards[] = new Guard(
                    fn () => $this->var <= $max,
                    fn () => "$this->name must be at most $max, $this->var given",
                );

                return $this;
            }

            throw new Exception("'max' can only be used for string|int|float");
        }

        if ($method === 'in') {
            if ($this->type === 'string') {
                $this->guards[] = new Guard(
                    fn () => in_array($this->var, $args),
                    fn () => "$this->name must be one of ".implode(', ', $args),
                );

                return $this;
            }

            throw new Exception("'in' can only be used for type string");
        }

        if ($method === 'email') {
            if ($this->type === 'string') {
                $this->guards[] = new Guard(
                    fn () => filter_var($this->var, FILTER_VALIDATE_EMAIL),
                    fn () => "$this->name must be an email address",
                );

                return $this;
            }

            throw new Exception("'email' can only be used for type string");
        }

        throw new Exception("unknown validation rule $method");
    }

    /**
     * @return list<ValidationException>
     */
    private function validate(): array
    {
        if ($this->var === null && $this->nullable) {
            return [];
        }

        if (! $this->nullable) {
            $this->guards[] = new Guard(
                fn () => isset($this->var),
                fn () => "$this->name must not be null",
            );
        }

        $errors = [];

        foreach ($this->guards as $guard) {
            try {
                $guard->check();
            } catch (ValidationException $e) {
                $errors[] = $e;
            }
        }

        return $errors;
    }

    /**
     * @return list<ValidationException>
     */
    private function errors(): array
    {
        if (! isset($this->errors)) {
            $this->errors = $this->validate();
        }

        return $this->errors;
    }

    /**
     * @return list<ValidationException>
     */
    public function get(): array
    {
        return $this->errors();
    }

    public function assert(): static
    {
        foreach ($this->errors() as $error) {
            throw $error;
        }

        return $this;
    }

    public function var(): mixed
    {
        foreach ($this->mutators as $mutator) {
            $this->var = $mutator();
        }

        return [$this->name => $this->var];
    }
}
