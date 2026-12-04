<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Falta una variable de configuración o tiene un valor inválido. */
final class ConfigurationException extends RuntimeException
{
}
