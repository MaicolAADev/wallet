<?php

declare(strict_types=1);

namespace App\Http;

use App\Config\Config;
use App\Config\Environment;
use App\Container;
use App\Exceptions\HttpException;
use App\Support\ErrorHandler;
use Throwable;

/**
 * Atiende cada petición: autenticación, ruteo, manejo de errores y
 * headers de seguridad.
 */
final class Kernel
{
    private const SECURITY_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'same-origin',
        // form-action incluye Stripe porque el POST del depósito redirige a Checkout.
        'Content-Security-Policy' => "default-src 'self'; script-src https://cdn.jsdelivr.net; "
            . "style-src 'self' https://cdn.jsdelivr.net; img-src 'self' data:; "
            . "form-action 'self' https://checkout.stripe.com; frame-ancestors 'none'; base-uri 'none'",
    ];

    private readonly Router $router;

    public function __construct(private readonly Container $container)
    {
        $this->router = $this->buildRouter();
    }

    public static function boot(string $rootDir): self
    {
        ErrorHandler::register();

        $config = Config::fromEnvironment(Environment::load($rootDir . '/.env'));
        date_default_timezone_set($config->app->timezone);

        return new self(new Container($config, $rootDir));
    }

    public function handle(Request $request): Response
    {
        try {
            $route = $this->router->match($request->method(), $this->container->urls()->routePath($request->path()));
            $auth = $this->container->auth();

            $response = $route->requiresAuth && !$auth->check($request)
                ? $auth->challenge()
                : $route->handle($request);
        } catch (HttpException $e) {
            $response = $this->container->view()->error($e->status(), $e->getMessage());
        } catch (Throwable $e) {
            $this->container->logger()->error('Error no controlado en ' . $request->method() . ' ' . $request->path(), $e);
            $message = $this->container->config->app->debug ? $e->getMessage() : 'Ocurrió un error inesperado.';
            $response = $this->container->view()->error(500, $message);
        }

        foreach (self::SECURITY_HEADERS as $name => $value) {
            $response = $response->withHeader($name, $value);
        }
        return $response;
    }

    private function buildRouter(): Router
    {
        $c = $this->container;
        $router = new Router();

        $router->get(Paths::HOME, fn (Request $r) => $c->walletController()->index($r));

        $router->get(Paths::DEPOSIT_FORM, fn (Request $r) => $c->depositController()->create($r));
        $router->post(Paths::DEPOSIT_STORE, fn (Request $r) => $c->depositController()->store($r));
        $router->get(Paths::DEPOSIT_SUCCESS, fn (Request $r) => $c->depositController()->success($r));
        $router->get(Paths::DEPOSIT_CANCEL, fn (Request $r) => $c->depositController()->cancel($r));

        $router->get(Paths::PAYMENT_STATUS, fn (Request $r) => $c->paymentStatusController()->show($r));
        $router->post(Paths::PAYMENT_SYNC, fn (Request $r) => $c->paymentStatusController()->sync($r));

        // Stripe no envía credenciales: este endpoint se protege con la firma del webhook.
        $router->post(
            Paths::STRIPE_WEBHOOK,
            fn (Request $r) => $c->stripeWebhookController()->handle($r),
            requiresAuth: false
        );

        return $router;
    }
}
