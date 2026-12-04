<?php

declare(strict_types=1);

namespace App\Http;

use App\Exceptions\HttpException;
use Closure;

final class Router
{
    /** @var array<string, array<string, Route>> ruta => método => Route */
    private array $routes = [];

    /** @param Closure(Request): Response $handler */
    public function get(string $path, Closure $handler, bool $requiresAuth = true): void
    {
        $this->add('GET', $path, $handler, $requiresAuth);
    }

    /** @param Closure(Request): Response $handler */
    public function post(string $path, Closure $handler, bool $requiresAuth = true): void
    {
        $this->add('POST', $path, $handler, $requiresAuth);
    }

    /** @throws HttpException 404 si la ruta no existe, 405 si existe con otro método */
    public function match(string $method, string $path): Route
    {
        $routesForPath = $this->routes[$path] ?? throw HttpException::notFound();
        return $routesForPath[$method] ?? throw HttpException::methodNotAllowed();
    }

    /** @param Closure(Request): Response $handler */
    private function add(string $method, string $path, Closure $handler, bool $requiresAuth): void
    {
        $this->routes[$path][$method] = new Route($method, $path, $handler, $requiresAuth);
    }
}
