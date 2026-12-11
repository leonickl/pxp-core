<?php

namespace PXP\Router;

class RouteTree
{
    /**
     * @var array<string, string>
     */
    private array $params = [];

    /**
     * @param  array<string, RouteTree|null>  $children
     * @param  array<string, RouteAction>  $methods
     */
    private function __construct(private array $children, private array $methods = []) {}

    private static function empty(): self
    {
        return new self(children: [], methods: []);
    }

    /**
     * @param  array<string, array<string, RouteAction>>  $routes
     */
    public static function build(array $routes): self
    {
        $tree = self::empty();

        foreach ($routes as $route => $content) {
            $split = explode('/', trim($route, '/'));

            $tree->children($split)?->methods($content);
        }

        return $tree;
    }

    private function child(string $key): ?self
    {
        if (! array_key_exists($key, $this->children)) {
            $this->children[$key] = self::empty();
        }

        return $this->children[$key];
    }

    /**
     * @param  list<string>  $keys
     */
    private function children(array $keys): ?self
    {
        if (count($keys) === 0 || count($keys) === 1 && $keys[0] === '') {
            return $this;
        }

        return $this
            ->child(array_shift($keys))
            ?->children($keys);
    }

    /**
     * @param  string|list<string>  $keys
     * @param  array<string, string>  $params
     */
    private function match(string|array $keys, array &$params): ?self
    {
        // match a url part
        if (is_string($keys)) {
            // at first match fully specified paths
            foreach ($this->children as $key => $child) {
                if ($key === $keys) {
                    return $child;
                }
            }

            // then try with path arguments
            foreach ($this->children as $key => $child) {
                if (str_starts_with($key, '{') && str_ends_with($key, '}')) {
                    $params[substr($key, 1, -1)] = rawurldecode($keys);

                    return $child;
                }
            }

            // or and don't find anything :/
            return null;
        }

        // arrived at end of url
        if (count($keys) === 0 || count($keys) === 1 && $keys[0] === '') {
            return $this;
        }

        // match first url part and then the rest
        return $this->match(array_shift($keys), $params)?->match($keys, $params);
    }

    /**
     * @param  array<string, RouteAction>  $methods
     */
    private function methods(array $methods): void
    {
        $this->methods = $methods;
    }

    public function find(string $route): ?self
    {
        $this->params = [];
        $params = [];
        $result = $this->match(explode('/', trim($route, '/')), $params);
        $this->params = $params;

        return $result;
    }

    /**
     * @return ($method is null ? array<string, RouteAction> : ?RouteAction)
     */
    public function method(?string $method = null): array|RouteAction|null
    {
        if ($method === null) {
            return $this->methods;
        }

        return $this->methods[$method] ?? null;
    }

    /**
     * @param  array<string, mixed>|string|null  $param
     * @return array<string, mixed>|mixed|null
     */
    public function param(null|string|array $param = null)
    {
        if (is_array($param)) {
            $this->params = [...$this->params, ...$param];
        }

        if (is_string($param)) {
            return $this->params[$param] ?? null;
        }

        return $this->params;
    }
}
