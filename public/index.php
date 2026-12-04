<?php

declare(strict_types=1);

/**
 * Front controller: todas las peticiones entran por aquí.
 */

use App\Http\Kernel;
use App\Http\Request;

require __DIR__ . '/../src/autoload.php';

Kernel::boot(dirname(__DIR__))
    ->handle(Request::fromGlobals())
    ->send();
