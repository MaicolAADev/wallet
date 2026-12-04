<?php

declare(strict_types=1);

namespace App\Stripe\Exceptions;

use RuntimeException;

/** El webhook no tiene una firma válida o su contenido no es un evento. */
final class InvalidWebhookException extends RuntimeException
{
}
