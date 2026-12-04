<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\FlashType;
use App\Exceptions\HttpException;
use App\Exceptions\PaymentMismatchException;
use App\Exceptions\ValidationException;
use App\Http\Paths;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Http\UrlGenerator;
use App\Services\PaymentLookupService;
use App\Stripe\Exceptions\StripeApiException;
use App\View\View;

final class PaymentStatusController
{
    public function __construct(
        private readonly View $view,
        private readonly Session $session,
        private readonly UrlGenerator $urls,
        private readonly PaymentLookupService $lookup,
    ) {
    }

    /** GET: consulta el estado de un pago en Stripe. */
    public function show(Request $request): Response
    {
        return $this->view->render('payments/status', 'Consultar estado', Paths::PAYMENT_STATUS, [
            'result' => $this->lookup->lookup($request->query('id')),
        ]);
    }

    /** POST: aplica al depósito local el estado que reporta Stripe. */
    public function sync(Request $request): Response
    {
        if (!$this->session->isValidCsrfToken($request->post('csrf'))) {
            throw HttpException::invalidCsrfToken();
        }

        $stripeId = $request->post('id');

        try {
            $transaction = $this->lookup->sync($stripeId);
            if ($transaction === null) {
                $this->session->flash(FlashType::WARNING, 'Este pago de Stripe no corresponde a ningún depósito de la app.');
            } else {
                $this->session->flash(FlashType::SUCCESS, sprintf(
                    'Transacción #%d sincronizada. Estado actual: %s%s',
                    $transaction->id,
                    $transaction->status->label(),
                    $transaction->isCredited() ? ' (abonada a la billetera).' : '.'
                ));
            }
        } catch (ValidationException | StripeApiException | PaymentMismatchException $e) {
            $this->session->flash(FlashType::DANGER, 'No se pudo sincronizar: ' . $e->getMessage());
        }

        return Response::redirect($this->urls->path(Paths::PAYMENT_STATUS, ['id' => $stripeId]));
    }
}
