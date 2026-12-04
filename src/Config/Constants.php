<?php

declare(strict_types=1);

namespace App\Config;

/**
 * Valores fijos de la aplicación. Lo que cambia por ambiente va en .env
 * (ver Config); lo que es regla de la app o de Stripe va aquí.
 */
final class Constants
{
    public const APP_NAME = 'Stripe Wallet';

    // Valores por defecto de la configuración
    public const DEFAULT_TIMEZONE = 'America/Bogota';
    public const DEFAULT_DB_HOST = '127.0.0.1';
    public const DEFAULT_DB_PORT = 5432;

    // Depósitos
    /** Límite de la app por depósito, en unidades mayores de la moneda (10.000 USD). */
    public const MAX_DEPOSIT_MAJOR_UNITS = 10_000;
    public const CHECKOUT_PRODUCT_NAME = 'Recarga de billetera';
    /** Bytes aleatorios del token anti doble envío del formulario de depósito. */
    public const DEPOSIT_FORM_TOKEN_BYTES = 16;

    // Listados
    public const LATEST_TRANSACTIONS_LIMIT = 20;

    // Stripe
    public const STRIPE_API_BASE_URL = 'https://api.stripe.com/v1/';
    /** Versión fijada para que la forma de las respuestas no cambie sin aviso. */
    public const STRIPE_API_VERSION = '2024-06-20';
    public const STRIPE_CONNECT_TIMEOUT_SECONDS = 10;
    public const STRIPE_TIMEOUT_SECONDS = 30;
    public const STRIPE_MAX_RETRIES = 2;
    public const STRIPE_RETRY_BASE_DELAY_MS = 250;
    /** Antigüedad máxima aceptada de un webhook firmado (protege contra reenvíos). */
    public const WEBHOOK_TOLERANCE_SECONDS = 300;

    // Sesión
    public const SESSION_NAME = 'wallet_session';

    private function __construct()
    {
    }
}
