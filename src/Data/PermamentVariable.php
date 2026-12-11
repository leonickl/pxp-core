<?php

namespace PXP\Data;

use RuntimeException;

class PermamentVariable
{
    public function __construct(private string $name)
    {
        if (! preg_match('/^[A-Za-z0-9_.-]+$/', $name)) {
            throw new RuntimeException("Invalid permanent variable name '$name'");
        }
    }

    private function file(): string
    {
        return path("database/.$this->name.var");
    }

    public function get(mixed $default = null): mixed
    {
        if (! file_exists($this->file())) {
            return $default;
        }

        $contents = file_get_contents($this->file());

        if ($contents === false) {
            return $default;
        }

        $value = unserialize($contents, ['allowed_classes' => false]);

        return $value === false && $contents !== serialize(false)
            ? $default
            : $value;
    }

    public function set(mixed $value): void
    {
        file_put_contents($this->file(), serialize($value));
    }
}
