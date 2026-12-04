<?php

declare(strict_types=1);

namespace App\Config;

use App\Exceptions\ConfigurationException;

/**
 * Variables de configuración. Lee el archivo .env y les da prioridad a las
 * variables reales del entorno (servidor, Docker, CI), igual que dotenv.
 */
final class Environment
{
    /** @param array<string, string> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(string $envFile): self
    {
        $values = is_file($envFile) ? self::parseFile($envFile) : [];

        foreach (getenv() as $key => $value) {
            $values[$key] = $value;
        }

        return new self($values);
    }

    /** @param array<string, string> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function get(string $key, string $default = ''): string
    {
        $value = $this->values[$key] ?? '';
        return $value === '' ? $default : $value;
    }

    /** @throws ConfigurationException si la variable no existe o está vacía. */
    public function require(string $key): string
    {
        $value = $this->values[$key] ?? '';
        if ($value === '') {
            throw new ConfigurationException("Falta la variable {$key} en .env.");
        }
        return $value;
    }

    public function int(string $key, int $default): int
    {
        $value = $this->get($key);
        if ($value === '') {
            return $default;
        }
        if (!ctype_digit($value)) {
            throw new ConfigurationException("La variable {$key} debe ser un número entero.");
        }
        return (int) $value;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);
        return $value === '' ? $default : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /** @return array<string, string> */
    private static function parseFile(string $file): array
    {
        $values = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $values[trim($key)] = self::parseValue(trim($value));
        }
        return $values;
    }

    private static function parseValue(string $value): string
    {
        $quote = $value[0] ?? '';
        if ($quote === '"' || $quote === "'") {
            $end = strpos($value, $quote, 1);
            if ($end !== false) {
                return substr($value, 1, $end - 1);
            }
        }

        // Sin comillas, " #" inicia un comentario al final de la línea.
        $commentAt = strpos($value, ' #');
        return trim($commentAt === false ? $value : substr($value, 0, $commentAt));
    }
}
