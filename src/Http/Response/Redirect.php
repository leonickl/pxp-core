<?php

namespace PXP\Http\Response;

use Exception;

class Redirect extends Response
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(private string $path, private array $data) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function path(string $path, array $data = []): Redirect
    {
        return new Redirect($path, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $params
     */
    public static function route(string $route, array $data = [], array $params = []): Redirect
    {
        return new Redirect(route($route, ...$params), $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function back(array $data = []): Redirect
    {
        return new Redirect($_SERVER['HTTP_REFERER'] ?? '/', $data);
    }

    public function output(): string
    {
        if ($this->data) {
            session($this->data);
        }

        if (! preg_match('~^/[a-zA-Z0-9/_\-.%?=&#+]*$~', $this->path) || str_starts_with($this->path, '//')) {
            throw new Exception("Invalid redirect path '$this->path'");
        }

        $this->status(302);
        $this->header('Location', $this->path);

        return '';
    }
}
