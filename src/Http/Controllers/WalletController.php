<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Config\Constants;
use App\Http\Paths;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\TransactionRepository;
use App\Repositories\WalletRepository;
use App\View\View;

final class WalletController
{
    public function __construct(
        private readonly View $view,
        private readonly WalletRepository $wallets,
        private readonly TransactionRepository $transactions,
    ) {
    }

    /** Saldo de cada billetera y últimos depósitos. */
    public function index(Request $request): Response
    {
        return $this->view->render('wallets/index', 'Billeteras', Paths::HOME, [
            'wallets' => $this->wallets->all(),
            'transactions' => $this->transactions->latest(Constants::LATEST_TRANSACTIONS_LIMIT),
        ]);
    }
}
