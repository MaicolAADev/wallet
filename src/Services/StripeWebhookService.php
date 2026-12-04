<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Enums\TransactionStatus;
use App\Exceptions\PaymentMismatchException;
use App\Models\Transaction;
use App\Repositories\WebhookEventRepository;
use App\Services\Dto\WebhookResult;
use App\Stripe\Exceptions\InvalidWebhookException;
use App\Stripe\Objects\StripeEvent;
use App\Stripe\StripeEventType;
use App\Stripe\WebhookSignatureVerifier;
use App\Support\Logger;
use Throwable;

/**
 * Procesa los webhooks de Stripe:
 *  1. Verifica la firma.
 *  2. Registra el evento y lo bloquea (deduplicación atómica).
 *  3. Lo aplica al depósito con PaymentSyncService.
 * Los pasos 2 y 3 ocurren en una sola transacción de BD.
 */
final class StripeWebhookService
{
    public function __construct(
        private readonly Database $db,
        private readonly WebhookEventRepository $events,
        private readonly PaymentSyncService $payments,
        private readonly WebhookSignatureVerifier $verifier,
        private readonly Logger $logger,
    ) {
    }

    /**
     * @throws InvalidWebhookException si la firma no es válida
     * @throws Throwable               si falla el procesamiento (Stripe lo reintentará)
     */
    public function handle(string $payload, string $signatureHeader): WebhookResult
    {
        $event = $this->verifier->verify($payload, $signatureHeader);

        try {
            return $this->db->transaction(function () use ($event, $payload): WebhookResult {
                if (!$this->events->claim($event->id, $event->type, $payload)) {
                    return WebhookResult::duplicate();
                }

                $result = $this->dispatch($event);
                $this->events->markProcessed($event->id);
                return $result;
            });
        } catch (PaymentMismatchException $e) {
            // Reintentar no lo arreglaría: queda registrado para revisión y se
            // responde 200 para que Stripe no lo reenvíe durante días.
            $this->logger->warning("Webhook {$event->id} rechazado: {$e->getMessage()}");
            $this->events->recordFailure($event->id, $event->type, $payload, $e->getMessage(), processed: true);
            return WebhookResult::rejected($e->getMessage());
        } catch (Throwable $e) {
            $this->recordFailureSafely($event, $payload, $e);
            throw $e;
        }
    }

    /** @throws PaymentMismatchException */
    private function dispatch(StripeEvent $event): WebhookResult
    {
        $type = $event->knownType();
        if ($type === null) {
            return WebhookResult::ignored();
        }

        return WebhookResult::processed($this->applyEvent($type, $event));
    }

    /** @throws PaymentMismatchException */
    private function applyEvent(StripeEventType $type, StripeEvent $event): ?Transaction
    {
        return match ($type) {
            StripeEventType::CHECKOUT_SESSION_COMPLETED,
            StripeEventType::CHECKOUT_SESSION_ASYNC_PAYMENT_SUCCEEDED,
            StripeEventType::CHECKOUT_SESSION_EXPIRED => $this->payments->syncCheckoutSession($event->checkoutSession()),

            // Cuando falla un pago asíncrono la sesión sigue "complete/unpaid";
            // lo que indica la falla es el tipo de evento.
            StripeEventType::CHECKOUT_SESSION_ASYNC_PAYMENT_FAILED => $this->payments->syncCheckoutSession(
                $event->checkoutSession(),
                TransactionStatus::FAILED
            ),

            StripeEventType::PAYMENT_INTENT_SUCCEEDED,
            StripeEventType::PAYMENT_INTENT_PROCESSING,
            StripeEventType::PAYMENT_INTENT_PAYMENT_FAILED,
            StripeEventType::PAYMENT_INTENT_CANCELED => $this->payments->syncPaymentIntent($event->paymentIntent()),

            StripeEventType::CHARGE_REFUNDED => $this->payments->applyRefund($event->charge()),

            StripeEventType::CHARGE_DISPUTE_CREATED,
            StripeEventType::CHARGE_DISPUTE_CLOSED => $this->payments->applyDispute($event->dispute()),
        };
    }

    private function recordFailureSafely(StripeEvent $event, string $payload, Throwable $error): void
    {
        try {
            $this->events->recordFailure($event->id, $event->type, $payload, $error->getMessage(), processed: false);
        } catch (Throwable $e) {
            // Si la BD no responde no hay dónde guardar el error; queda en el log.
            $this->logger->error("No se pudo registrar la falla del webhook {$event->id}", $e);
        }
    }
}
