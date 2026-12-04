<?php
/**
 * Constantes de la aplicación. Los valores que cambian por entorno van en .env.
 */

declare(strict_types=1);

/** Carpetas de src/ donde el autoload busca las clases. */
const AUTOLOAD_FOLDERS = ['Models', 'Repositories', 'Services'];

/** Moneda por defecto si .env no define APP_CURRENCY. */
const DEFAULT_CURRENCY = 'usd';

/** Zona horaria por defecto si .env no define APP_TIMEZONE. */
const DEFAULT_TIMEZONE = 'America/Bogota';

/** Host de PostgreSQL por defecto. */
const DEFAULT_DB_HOST = '127.0.0.1';

/** Puerto de PostgreSQL por defecto. */
const DEFAULT_DB_PORT = '5432';

/** Valor máximo de una columna INTEGER de PostgreSQL. */
const MAX_DB_INT = 2_147_483_647;

/** Símbolo de cada moneda al mostrar montos. Las monedas deben usar 2 decimales. */
const CURRENCY_SYMBOLS = [
    'usd' => '$',
    'cop' => '$',
    'mxn' => '$',
    'eur' => '€',
];

/** Monto mínimo de un depósito en centavos (mínimo que acepta Stripe). */
const MIN_DEPOSIT_AMOUNT = 50;

/** Monto máximo de un depósito en centavos. */
const MAX_DEPOSIT_AMOUNT = 1_000_000;

/** Formato del monto escrito en el formulario: hasta 7 enteros y 2 decimales. */
const DEPOSIT_AMOUNT_PATTERN = '/^\d{1,7}(\.\d{1,2})?$/';

/** Modo de la sesión de Checkout: pago único. */
const CHECKOUT_MODE = 'payment';

/** Cantidad de la línea de cobro: un depósito es una sola línea. */
const CHECKOUT_QUANTITY = 1;

/** Página a la que Stripe devuelve al usuario después de pagar. */
const CHECKOUT_SUCCESS_PATH = 'success.php';

/** Página a la que Stripe devuelve al usuario si cancela. */
const CHECKOUT_CANCEL_PATH = 'deposit.php';

/** Prefijo de la llave de idempotencia al crear la sesión de Checkout. */
const CHECKOUT_IDEMPOTENCY_PREFIX = 'deposit-';

/** URL base de la API REST de Stripe. */
const STRIPE_API_URL = 'https://api.stripe.com/v1/';

/** Versión de la API de Stripe, fijada para que las respuestas no cambien sin aviso. */
const STRIPE_API_VERSION = '2024-06-20';

/** Segundos máximos para conectar con Stripe. */
const STRIPE_CONNECT_TIMEOUT = 10;

/** Segundos máximos para una petición a Stripe. */
const STRIPE_REQUEST_TIMEOUT = 30;

/** Valor del campo "object" de una sesión de Checkout. */
const STRIPE_OBJECT_CHECKOUT_SESSION = 'checkout.session';

/** Valor del campo "object" de un PaymentIntent. */
const STRIPE_OBJECT_PAYMENT_INTENT = 'payment_intent';

/** Prefijo de los IDs de PaymentIntent. */
const STRIPE_PAYMENT_INTENT_PREFIX = 'pi_';

/** Formato de un ID consultable: PaymentIntent o sesión de Checkout. */
const STRIPE_ID_PATTERN = '/^(pi|cs_test|cs_live)_[A-Za-z0-9]+$/';

/** Formato del ID de una sesión de Checkout. */
const STRIPE_SESSION_ID_PATTERN = '/^cs_(test|live)_[A-Za-z0-9]+$/';

/** Sesión de Checkout abierta: el usuario todavía puede pagar. */
const STRIPE_SESSION_OPEN = 'open';

/** Sesión de Checkout completada. */
const STRIPE_SESSION_COMPLETE = 'complete';

/** Sesión de Checkout expirada sin pago. */
const STRIPE_SESSION_EXPIRED = 'expired';

/** payment_status de una sesión que ya no tiene cobro pendiente. */
const STRIPE_SESSION_PAID_STATUSES = ['paid', 'no_payment_required'];

/** PaymentIntent cobrado. */
const STRIPE_PI_SUCCEEDED = 'succeeded';

/** PaymentIntent con un método de pago asíncrono que aún no confirma. */
const STRIPE_PI_PROCESSING = 'processing';

/** PaymentIntent cancelado. */
const STRIPE_PI_CANCELED = 'canceled';

/** PaymentIntent esperando un método de pago; con last_payment_error, el último intento fue rechazado. */
const STRIPE_PI_REQUIRES_PAYMENT_METHOD = 'requires_payment_method';

/** Evento de un pago asíncrono rechazado; la sesión llega como complete + unpaid. */
const STRIPE_EVENT_ASYNC_PAYMENT_FAILED = 'checkout.session.async_payment_failed';

/** Eventos de webhook que cambian el estado de un depósito. */
const STRIPE_HANDLED_EVENTS = [
    'checkout.session.completed',
    'checkout.session.async_payment_succeeded',
    STRIPE_EVENT_ASYNC_PAYMENT_FAILED,
    'checkout.session.expired',
    'payment_intent.succeeded',
    'payment_intent.processing',
    'payment_intent.payment_failed',
    'payment_intent.canceled',
];

/** Tolerancia en segundos para el timestamp de la firma de un webhook. */
const WEBHOOK_TOLERANCE_SECONDS = 300;

/** Color de Bootstrap del badge de cada estado. El texto está en labels.php. */
const STATUS_COLORS = [
    'pending'                 => 'warning',
    'processing'              => 'info',
    'succeeded'               => 'success',
    'failed'                  => 'danger',
    'canceled'                => 'secondary',
    'expired'                 => 'secondary',
    'paid'                    => 'success',
    'no_payment_required'     => 'success',
    'unpaid'                  => 'warning',
    'complete'                => 'success',
    'open'                    => 'warning',
    'requires_payment_method' => 'warning',
    'requires_action'         => 'warning',
    'requires_confirmation'   => 'warning',
    'requires_capture'        => 'info',
];

/** Color del badge para un estado desconocido. */
const STATUS_UNKNOWN_COLOR = 'light text-dark';

/** Cantidad de transacciones que muestra el inicio. */
const LATEST_TRANSACTIONS_LIMIT = 20;
