<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Petición HTTP. Encapsula $_GET, $_POST y $_SERVER para que el resto del
 * código no lea superglobales y reciba siempre valores con su tipo.
 */
final class Request
{
    /** Más dígitos no caben con seguridad en un INT de PostgreSQL. */
    private const MAX_INT_DIGITS = 9;

    /**
     * @param array<array-key, mixed> $query
     * @param array<array-key, mixed> $post
     * @param array<array-key, mixed> $server
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $post,
        private readonly array $server,
        private readonly string $body,
    ) {
    }

    public static function fromGlobals(): self
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            is_string($path) && $path !== '' ? $path : '/',
            $_GET,
            $_POST,
            $_SERVER,
            (string) file_get_contents('php://input'),
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /** Parámetro de la URL; '' si no existe o no es texto. */
    public function query(string $key): string
    {
        return self::stringValue($this->query[$key] ?? null);
    }

    public function queryInt(string $key): ?int
    {
        return self::intValue($this->query($key));
    }

    /** Campo del formulario; '' si no existe o no es texto. */
    public function post(string $key): string
    {
        return self::stringValue($this->post[$key] ?? null);
    }

    public function postInt(string $key): ?int
    {
        return self::intValue($this->post($key));
    }

    public function header(string $name): string
    {
        return self::stringValue($this->server['HTTP_' . strtoupper(str_replace('-', '_', $name))] ?? null);
    }

    /** Cuerpo crudo (necesario para verificar la firma de los webhooks). */
    public function body(): string
    {
        return $this->body;
    }

    public function basicCredentials(): ?BasicCredentials
    {
        $user = $this->server['PHP_AUTH_USER'] ?? null;
        if (is_string($user)) {
            return new BasicCredentials($user, self::stringValue($this->server['PHP_AUTH_PW'] ?? null));
        }

        // Con PHP-FPM/CGI el header no se traduce a PHP_AUTH_*.
        $header = self::stringValue($this->server['HTTP_AUTHORIZATION'] ?? $this->server['REDIRECT_HTTP_AUTHORIZATION'] ?? null);
        if (!str_starts_with($header, 'Basic ')) {
            return null;
        }
        $decoded = base64_decode(substr($header, 6), true);
        if ($decoded === false || !str_contains($decoded, ':')) {
            return null;
        }
        [$username, $password] = explode(':', $decoded, 2);
        return new BasicCredentials($username, $password);
    }

    private static function stringValue(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private static function intValue(string $value): ?int
    {
        return $value !== '' && ctype_digit($value) && strlen($value) <= self::MAX_INT_DIGITS ? (int) $value : null;
    }
}
