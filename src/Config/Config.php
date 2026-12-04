<?php

declare(strict_types=1);

namespace App\Config;

/**
 * Configuración tipada de la aplicación. Es el único lugar que lee
 * variables de entorno; el resto del código recibe estos objetos.
 */
final class Config
{
    public function __construct(
        public readonly AppConfig $app,
        public readonly DatabaseConfig $database,
        public readonly StripeConfig $stripe,
        public readonly AdminConfig $admin,
    ) {
    }

    public static function fromEnvironment(Environment $env): self
    {
        return new self(
            new AppConfig(
                url: rtrim($env->require('APP_URL'), '/'),
                timezone: $env->get('APP_TIMEZONE', Constants::DEFAULT_TIMEZONE),
                debug: $env->bool('APP_DEBUG'),
            ),
            new DatabaseConfig(
                host: $env->get('DB_HOST', Constants::DEFAULT_DB_HOST),
                port: $env->int('DB_PORT', Constants::DEFAULT_DB_PORT),
                name: $env->require('DB_NAME'),
                user: $env->require('DB_USER'),
                password: $env->get('DB_PASSWORD'),
            ),
            new StripeConfig(
                secretKey: $env->require('STRIPE_SECRET_KEY'),
                webhookSecret: $env->get('STRIPE_WEBHOOK_SECRET'),
                caBundle: $env->get('CURL_CA_BUNDLE'),
            ),
            new AdminConfig(
                username: $env->require('ADMIN_USER'),
                password: $env->require('ADMIN_PASSWORD'),
            ),
        );
    }
}
