<?php

declare(strict_types=1);

namespace App\Http;

use App\Config\AdminConfig;
use App\Config\Constants;

/**
 * Protege el panel con HTTP Basic. Sin esto cualquiera podría ver saldos,
 * correos y pagos de todos los usuarios o crear depósitos a su nombre.
 */
final class BasicAuthGuard
{
    public function __construct(private readonly AdminConfig $admin)
    {
    }

    public function check(Request $request): bool
    {
        $credentials = $request->basicCredentials();
        if ($credentials === null) {
            return false;
        }

        // Se comparan ambos siempre, en tiempo constante, para no revelar
        // por el tiempo de respuesta cuál de los dos falló.
        $validUser = hash_equals($this->admin->username, $credentials->username);
        $validPassword = hash_equals($this->admin->password, $credentials->password);

        return $validUser && $validPassword;
    }

    public function challenge(): Response
    {
        return Response::html('<h1>Autenticación requerida</h1>', 401)
            ->withHeader('WWW-Authenticate', 'Basic realm="' . Constants::APP_NAME . '", charset="UTF-8"');
    }
}
