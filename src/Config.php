<?php

declare(strict_types=1);

/**
 * Configuración de la aplicación leída desde .env.
 */
class Config
{
    /** @var array<string, string> */
    private static array $values = [];

    /**
     * Lee el archivo .env (líneas CLAVE=valor).
     *
     * @param string $file Ruta del archivo .env.
     * @return void
     */
    public static function load(string $file): void
    {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            self::$values[$key] = trim($value, "\"'");
        }
    }

    /**
     * URL base de la app, sin barra final.
     *
     * @return string
     */
    public static function appUrl(): string
    {
        return rtrim(self::required('APP_URL'), '/');
    }

    /**
     * Moneda de las billeteras en minúsculas.
     *
     * @return string
     */
    public static function currency(): string
    {
        return strtolower(self::get('APP_CURRENCY', DEFAULT_CURRENCY));
    }

    /**
     * Zona horaria para mostrar las fechas.
     *
     * @return string
     */
    public static function timezone(): string
    {
        return self::get('APP_TIMEZONE', DEFAULT_TIMEZONE);
    }

    /**
     * Si se muestra el detalle de los errores.
     *
     * @return bool
     */
    public static function debug(): bool
    {
        return self::get('APP_DEBUG', 'false') === 'true';
    }

    /**
     * DSN de PDO para PostgreSQL.
     *
     * @return string
     */
    public static function dbDsn(): string
    {
        return sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            self::get('DB_HOST', DEFAULT_DB_HOST),
            self::get('DB_PORT', DEFAULT_DB_PORT),
            self::required('DB_NAME')
        );
    }

    /**
     * Usuario de la base de datos.
     *
     * @return string
     */
    public static function dbUser(): string
    {
        return self::required('DB_USER');
    }

    /**
     * Contraseña de la base de datos.
     *
     * @return string
     */
    public static function dbPassword(): string
    {
        return self::get('DB_PASSWORD', '');
    }

    /**
     * Llave secreta de Stripe (sk_test_...).
     *
     * @return string
     */
    public static function stripeSecretKey(): string
    {
        return self::required('STRIPE_SECRET_KEY');
    }

    /**
     * Secreto de firma de los webhooks (whsec_...).
     *
     * @return string
     */
    public static function stripeWebhookSecret(): string
    {
        return self::required('STRIPE_WEBHOOK_SECRET');
    }

    /**
     * Ruta del bundle de certificados CA para cURL, o '' para usar el del sistema.
     *
     * @return string
     */
    public static function curlCaBundle(): string
    {
        return self::get('CURL_CA_BUNDLE', '');
    }

    /**
     * Valor opcional de .env.
     *
     * @param string $key
     * @param string $default Valor si la variable no existe o está vacía.
     * @return string
     */
    private static function get(string $key, string $default): string
    {
        $value = self::$values[$key] ?? '';
        return $value !== '' ? $value : $default;
    }

    /**
     * Valor obligatorio de .env.
     *
     * @param string $key
     * @return string
     * @throws RuntimeException Si la variable no existe o está vacía.
     */
    private static function required(string $key): string
    {
        $value = self::$values[$key] ?? '';
        if ($value === '') {
            throw new RuntimeException(label('app.config_missing', ['key' => $key]));
        }
        return $value;
    }
}
