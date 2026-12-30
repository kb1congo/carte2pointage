<?php

declare(strict_types=1);

namespace App\Message\Handler;

use App\Message\ReconcilePaymentsMessage;
use App\Service\Payment\PaymentReconciliationService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ReconcilePaymentsMessageHandler
{
    public function __construct(
        private readonly PaymentReconciliationService $reconciliation,
    ) {
    }

    public function __invoke(ReconcilePaymentsMessage $message): void
    {
        $this->reconciliation->reconcile();
    }
}
