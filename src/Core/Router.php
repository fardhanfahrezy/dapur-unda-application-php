<?php

declare(strict_types=1);

namespace App\Core;

use App\Shared\Exceptions\HttpException;

final class Router
{
    /** @var array<int, array{method: string, pattern: string, handler: callable, middlewares: array}> */
    private array $routes = [];

    public function add(string $method, string $path, callable $handler, array $middlewares = []): void
    {
        $pattern = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $path) . '$#';
        $this->routes[] = [
            'method'      => strtoupper($method),
            'pattern'     => $pattern,
            'handler'     => $handler,
            'middlewares' => $middlewares,
        ];
    }

    public function dispatch(Request $request): void
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->getMethod()) {
                continue;
            }
            if (preg_match($route['pattern'], $request->getPath(), $matches) !== 1) {
                continue;
            }

            $params = array_filter($matches, static fn($k) => is_string($k), ARRAY_FILTER_USE_KEY);

            foreach ($route['middlewares'] as $middleware) {
                $middleware($request);
            }

            ($route['handler'])($request, $params);
            return;
        }

        throw new HttpException(404, 'ROUTE_NOT_FOUND', 'Endpoint tidak ditemukan.');
    }
}
