<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Construye URLs a partir de APP_URL. Soporta que la app viva en una
 * subcarpeta (p. ej. https://dominio.com/wallet).
 */
final class UrlGenerator
{
    private readonly string $baseUrl;
    private readonly string $basePath;

    public function __construct(string $appUrl)
    {
        $this->baseUrl = rtrim($appUrl, '/');
        $this->basePath = rtrim((string) parse_url($appUrl, PHP_URL_PATH), '/');
    }

    /** @param array<string, string|int> $query */
    public function path(string $path, array $query = []): string
    {
        return $this->basePath . $path . $this->queryString($query);
    }

    /** @param array<string, string|int> $query */
    public function absolute(string $path, array $query = []): string
    {
        return $this->baseUrl . $path . $this->queryString($query);
    }

    /** Ruta de la petición sin la subcarpeta de la app: "/wallet/deposits" => "/deposits". */
    public function routePath(string $requestPath): string
    {
        if ($this->basePath !== '' && str_starts_with($requestPath, $this->basePath)) {
            $requestPath = substr($requestPath, strlen($this->basePath));
        }
        $requestPath = '/' . trim($requestPath, '/');
        return $requestPath;
    }

    public function cookiePath(): string
    {
        return $this->basePath === '' ? '/' : $this->basePath . '/';
    }

    /** @param array<string, string|int> $query */
    private function queryString(array $query): string
    {
        return $query === [] ? '' : '?' . http_build_query($query);
    }
}
