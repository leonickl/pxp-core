<?php

namespace PXP\Http\Response;

abstract class Response
{
    protected int $status = 200;

    /**
     * @var array<string, string>
     */
    protected array $headers = [];

    public function status(int $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function header(string $name, string $value): static
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function sendHeaders(): static
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name.': '.$value);
        }

        return $this;
    }

    abstract public function output(): string;
}
