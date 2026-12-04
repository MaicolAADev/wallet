<?php

declare(strict_types=1);

namespace App\Config;

use App\Exceptions\ConfigurationException;

final class AppConfig
{
    public function __construct(
        public readonly string $url,
        public readonly string $timezone,
        public readonly bool $debug,
    ) {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new ConfigurationException('APP_URL no es una URL válida.');
        }
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            throw new ConfigurationException("APP_TIMEZONE \"{$timezone}\" no es una zona horaria válida.");
        }
    }

    public function isHttps(): bool
    {
        return parse_url($this->url, PHP_URL_SCHEME) === 'https';
    }
}
