<?php

declare(strict_types=1);

/**
 * Error al llamar a la API de Stripe. El código es el código HTTP de la
 * respuesta, o 0 si no hubo respuesta válida (error de red o JSON inválido).
 */
class StripeApiException extends RuntimeException
{
}
