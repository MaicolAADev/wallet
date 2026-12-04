<?php

declare(strict_types=1);

namespace App;

use App\Config\Config;
use App\Database\Database;
use App\Http\BasicAuthGuard;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\PaymentStatusController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\WalletController;
use App\Http\Session;
use App\Http\UrlGenerator;
use App\Repositories\TransactionRepository;
use App\Repositories\WalletRepository;
use App\Repositories\WebhookEventRepository;
use App\Services\DepositService;
use App\Services\PaymentLookupService;
use App\Services\PaymentSyncService;
use App\Services\StripeWebhookService;
use App\Stripe\StripeClient;
use App\Stripe\WebhookSignatureVerifier;
use App\Support\ErrorLogLogger;
use App\Support\Logger;
use App\View\View;

/**
 * Raíz de composición: aquí se arma el grafo de objetos. Cada servicio se
 * crea la primera vez que se pide y se reutiliza durante la petición.
 * Las clases reciben sus dependencias por constructor y no saben de aquí.
 */
final class Container
{
    private ?Database $database = null;
    private ?Logger $logger = null;
    private ?Session $session = null;
    private ?UrlGenerator $urls = null;
    private ?View $view = null;
    private ?StripeClient $stripe = null;
    private ?WalletRepository $wallets = null;
    private ?TransactionRepository $transactions = null;
    private ?WebhookEventRepository $webhookEvents = null;
    private ?PaymentSyncService $paymentSync = null;
    private ?DepositService $deposits = null;
    private ?PaymentLookupService $paymentLookup = null;
    private ?StripeWebhookService $webhooks = null;

    public function __construct(
        public readonly Config $config,
        private readonly string $rootDir,
    ) {
    }

    // Infraestructura

    public function database(): Database
    {
        return $this->database ??= new Database($this->config->database);
    }

    public function logger(): Logger
    {
        return $this->logger ??= new ErrorLogLogger();
    }

    public function urls(): UrlGenerator
    {
        return $this->urls ??= new UrlGenerator($this->config->app->url);
    }

    public function session(): Session
    {
        return $this->session ??= new Session($this->urls()->cookiePath(), $this->config->app->isHttps());
    }

    public function view(): View
    {
        return $this->view ??= new View($this->rootDir . '/views', $this->session(), $this->urls());
    }

    public function auth(): BasicAuthGuard
    {
        return new BasicAuthGuard($this->config->admin);
    }

    public function stripe(): StripeClient
    {
        return $this->stripe ??= new StripeClient($this->config->stripe);
    }

    // Repositorios

    public function wallets(): WalletRepository
    {
        return $this->wallets ??= new WalletRepository($this->database());
    }

    public function transactions(): TransactionRepository
    {
        return $this->transactions ??= new TransactionRepository($this->database());
    }

    public function webhookEvents(): WebhookEventRepository
    {
        return $this->webhookEvents ??= new WebhookEventRepository($this->database());
    }

    // Servicios

    public function paymentSync(): PaymentSyncService
    {
        return $this->paymentSync ??= new PaymentSyncService(
            $this->database(),
            $this->transactions(),
            $this->wallets(),
            $this->logger(),
        );
    }

    public function deposits(): DepositService
    {
        return $this->deposits ??= new DepositService(
            $this->wallets(),
            $this->transactions(),
            $this->stripe(),
            $this->paymentSync(),
            $this->urls(),
        );
    }

    public function paymentLookup(): PaymentLookupService
    {
        return $this->paymentLookup ??= new PaymentLookupService(
            $this->transactions(),
            $this->stripe(),
            $this->paymentSync(),
        );
    }

    public function webhooks(): StripeWebhookService
    {
        return $this->webhooks ??= new StripeWebhookService(
            $this->database(),
            $this->webhookEvents(),
            $this->paymentSync(),
            new WebhookSignatureVerifier($this->config->stripe->webhookSecret),
            $this->logger(),
        );
    }

    // Controladores

    public function walletController(): WalletController
    {
        return new WalletController($this->view(), $this->wallets(), $this->transactions());
    }

    public function depositController(): DepositController
    {
        return new DepositController(
            $this->view(),
            $this->session(),
            $this->urls(),
            $this->wallets(),
            $this->deposits(),
            $this->logger(),
        );
    }

    public function paymentStatusController(): PaymentStatusController
    {
        return new PaymentStatusController($this->view(), $this->session(), $this->urls(), $this->paymentLookup());
    }

    public function stripeWebhookController(): StripeWebhookController
    {
        return new StripeWebhookController(fn (): StripeWebhookService => $this->webhooks(), $this->logger());
    }
}
