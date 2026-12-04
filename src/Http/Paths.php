<?php

declare(strict_types=1);

namespace App\Http;

/** Rutas de la aplicación. Se usan en el router, los controladores y las vistas. */
final class Paths
{
    public const HOME = '/';
    public const DEPOSIT_FORM = '/deposits/new';
    public const DEPOSIT_STORE = '/deposits';
    public const DEPOSIT_SUCCESS = '/deposits/success';
    public const DEPOSIT_CANCEL = '/deposits/cancel';
    public const PAYMENT_STATUS = '/payments/status';
    public const PAYMENT_SYNC = '/payments/sync';
    public const STRIPE_WEBHOOK = '/webhooks/stripe';

    private function __construct()
    {
    }
}
