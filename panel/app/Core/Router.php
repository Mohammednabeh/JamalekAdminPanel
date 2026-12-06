<?php
/**
 * Router — minimal request router for the panel API (S1 builds on this).
 *
 * S0 scope: route registration + dispatch with {param} segments only.
 * No auth, no controllers yet — those arrive with S1 (core) and the
 * API contract in docs/API-CONTRACT-DRAFT.md.
 */
declare(strict_types=1);

namespace Jamalek\Admin\Core;

final class Router
{
    /** @var list<array{method: string, pattern: string, handler: callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $this->routes[] = ['method' => strtoupper($method), 'pattern' => $pattern, 'handler' => $handler];
    }

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    /**
     * Dispatch a request. Returns the handler's return value, or null when
     * no route matches (the caller turns that into a 404 envelope).
     *
     * @param array<string, string> $params filled with {param} captures.
     */
    public function dispatch(string $method, string $path, array &$params = []): mixed
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== strtoupper($method)) {
                continue;
            }
            $regex = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $route['pattern']) . '$#';
            if (preg_match($regex, $path, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                return ($route['handler'])($params);
            }
        }
        return null;
    }
}
