<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\FlashType;
use App\Exceptions\DuplicateDepositException;
use App\Exceptions\HttpException;
use App\Exceptions\PaymentMismatchException;
use App\Exceptions\ValidationException;
use App\Http\Paths;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Http\UrlGenerator;
use App\Repositories\WalletRepository;
use App\Services\DepositService;
use App\Stripe\Exceptions\StripeApiException;
use App\Support\Logger;
use App\View\View;

final class DepositController
{
    public function __construct(
        private readonly View $view,
        private readonly Session $session,
        private readonly UrlGenerator $urls,
        private readonly WalletRepository $wallets,
        private readonly DepositService $deposits,
        private readonly Logger $logger,
    ) {
    }

    /** GET: formulario de depósito. */
    public function create(Request $request): Response
    {
        return $this->form($request->queryInt('user_id'), '', []);
    }

    /** POST: registra el depósito y redirige a la página de pago de Stripe. */
    public function store(Request $request): Response
    {
        if (!$this->session->isValidCsrfToken($request->post('csrf'))) {
            throw HttpException::invalidCsrfToken();
        }

        $userId = $request->postInt(DepositService::FIELD_USER);
        $amount = $request->post(DepositService::FIELD_AMOUNT);
        $formToken = $request->post('form_token');

        try {
            return Response::redirect($this->deposits->start($userId ?? 0, $amount, $formToken));
        } catch (ValidationException $e) {
            // Si el problema es el formulario en sí, se entrega uno nuevo.
            $token = $e->has(DepositService::FIELD_FORM) ? null : $formToken;
            return $this->form($userId, $amount, $e->errors(), $token, 422);
        } catch (DuplicateDepositException $e) {
            $this->session->flash(FlashType::INFO, "El depósito #{$e->transaction->id} ya se había enviado. Este es su estado actual.");
            return Response::redirect($this->urls->path(Paths::PAYMENT_STATUS, ['id' => $e->transaction->id]));
        } catch (StripeApiException $e) {
            return $this->form($userId, $amount, ['stripe' => 'Stripe no pudo crear la sesión de pago: ' . $e->getMessage()], null, 502);
        }
    }

    /** GET: regreso desde Stripe después de pagar. */
    public function success(Request $request): Response
    {
        $confirmation = null;
        $error = null;

        try {
            $confirmation = $this->deposits->confirm($request->query('session_id'));
        } catch (ValidationException $e) {
            $error = $e->getMessage();
        } catch (StripeApiException $e) {
            $error = 'No se pudo consultar el pago en Stripe: ' . $e->getMessage();
        } catch (PaymentMismatchException $e) {
            $this->logger->warning('Pago que no coincide al volver de Stripe: ' . $e->getMessage());
            $error = 'El pago no coincide con el depósito registrado, así que no se abonó. ' . $e->getMessage();
        }

        return $this->view->render('deposits/success', 'Resultado del pago', '', [
            'confirmation' => $confirmation,
            'error' => $error,
        ]);
    }

    /** GET: el usuario volvió desde Stripe sin pagar. */
    public function cancel(Request $request): Response
    {
        $transactionId = $request->queryInt('transaction');

        try {
            $transaction = $transactionId === null ? null : $this->deposits->cancel($transactionId);
            if ($transaction !== null) {
                $this->session->flash(
                    FlashType::WARNING,
                    "Cancelaste el pago. El depósito #{$transaction->id} quedó en estado: {$transaction->status->label()}."
                );
            }
        } catch (StripeApiException | PaymentMismatchException $e) {
            $this->session->flash(FlashType::DANGER, 'No se pudo cancelar el depósito: ' . $e->getMessage());
        }

        return Response::redirect($this->urls->path(Paths::DEPOSIT_FORM));
    }

    /** @param array<string, string> $errors */
    private function form(?int $selectedUserId, string $amount, array $errors, ?string $formToken = null, int $status = 200): Response
    {
        $wallets = $this->wallets->all();

        return $this->view->render('deposits/form', 'Depositar', Paths::DEPOSIT_FORM, [
            'wallets' => $wallets,
            'limits' => $this->deposits->limitsForWallets($wallets),
            'selectedUserId' => $selectedUserId,
            'amount' => $amount,
            'errors' => $errors,
            'formToken' => $formToken ?? $this->deposits->newFormToken(),
        ], $status);
    }
}
