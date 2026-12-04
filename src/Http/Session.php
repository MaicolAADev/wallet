<?php

declare(strict_types=1);

namespace App\Http;

use App\Config\Constants;
use App\Enums\FlashType;

/**
 * Sesión PHP: mensajes flash y token CSRF. Se inicia solo cuando se usa,
 * así las rutas que no la necesitan (el webhook) no envían cookies.
 */
final class Session
{
    private const FLASH_KEY = '_flash';
    private const CSRF_KEY = '_csrf';
    private const CSRF_TOKEN_BYTES = 32;

    private bool $started = false;

    public function __construct(
        private readonly string $cookiePath,
        private readonly bool $secureCookie,
    ) {
    }

    public function flash(FlashType $type, string $message): void
    {
        $this->start();
        $_SESSION[self::FLASH_KEY][] = ['type' => $type->value, 'message' => $message];
    }

    /** Devuelve y borra los mensajes pendientes. @return list<FlashMessage> */
    public function pullFlashes(): array
    {
        $this->start();
        $stored = $_SESSION[self::FLASH_KEY] ?? [];
        unset($_SESSION[self::FLASH_KEY]);

        $messages = [];
        foreach (is_array($stored) ? $stored : [] as $item) {
            $type = FlashType::tryFrom((string) ($item['type'] ?? ''));
            if ($type !== null && is_string($item['message'] ?? null)) {
                $messages[] = new FlashMessage($type, $item['message']);
            }
        }
        return $messages;
    }

    public function csrfToken(): string
    {
        $this->start();
        if (!is_string($_SESSION[self::CSRF_KEY] ?? null)) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(self::CSRF_TOKEN_BYTES));
        }
        return $_SESSION[self::CSRF_KEY];
    }

    public function isValidCsrfToken(string $token): bool
    {
        return $token !== '' && hash_equals($this->csrfToken(), $token);
    }

    private function start(): void
    {
        if ($this->started) {
            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.use_strict_mode', '1');
            session_name(Constants::SESSION_NAME);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => $this->cookiePath,
                'secure' => $this->secureCookie,
                'httponly' => true,
                // Lax: la cookie viaja al volver desde Stripe (navegación GET) pero no en POST desde otros sitios.
                'samesite' => 'Lax',
            ]);
            session_start();
        }
        $this->started = true;
    }
}
