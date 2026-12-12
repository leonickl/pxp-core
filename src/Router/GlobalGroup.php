<?php

namespace PXP\Router;

use PXP\Http\Middleware\Middleware;

class GlobalGroup
{
    /**
     * @var list<class-string<Middleware>>
     */
    private array $preMiddlewares = [];

    /**
     * @var list<class-string<Middleware>>
     */
    private array $postMiddlewares = [];

    private static ?self $instance = null;

    private function __construct() {}

    public static function make(): self
    {
        if (self::$instance === null) {
            self::$instance = new self;
        }

        return self::$instance;
    }

    /**
     * @param  class-string<Middleware>  $middleware
     */
    public function preMiddleware(string $middleware): self
    {
        $this->preMiddlewares[] = $middleware;

        return $this;
    }

    /**
     * @param  class-string<Middleware>  $middleware
     */
    public function postMiddleware(string $middleware): self
    {
        $this->postMiddlewares[] = $middleware;

        return $this;
    }

    /**
     * @return list<class-string<Middleware>>
     */
    public function preMiddlewares(): array
    {
        return $this->preMiddlewares;
    }

    /**
     * @return list<class-string<Middleware>>
     */
    public function postMiddlewares(): array
    {
        return $this->postMiddlewares;
    }
}
