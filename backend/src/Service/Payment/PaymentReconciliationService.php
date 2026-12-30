<?php

declare(strict_types=1);

namespace App\Service\Payment;

use App\Domain\Payment\PaymentStatus;
use App\Provider\Payment\PaymentProviderInterface;
use App\Repository\PaymentIntentRepository;
use App\Repository\PaymentRepository;
use App\Service\Audit\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Réconciliation des paiements sans webhook (ou webhook retardé).
 * Interroge le fournisseur et passe par le même service de confirmation
 * idempotent que le webhook (D-038) : aucun double crédit possible.
 */
final class PaymentReconciliationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentIntentRepository $intents,
        private readonly PaymentRepository $payments,
        private readonly PaymentProviderInterface $provider,
        private readonly PaymentConfirmationService $confirmation,
        private readonly AuditLogger $auditLogger,
        private readonly int $reconcileAfterSeconds,
    ) {
    }

    /**
     * @return array<string, int> statistiques : processed, confirmed,
     *                             already_confirmed, pending, failed,
     *                             expired, anomalies, errors
     */
    public function reconcile(int $limit = 50): array
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $stats = [
            'processed' => 0,
            'confirmed' => 0,
            'already_confirmed' => 0,
            'pending' => 0,
            'failed' => 0,
            'expired' => 0,
            'anomalies' => 0,
            'errors' => 0,
        ];

        $intents = $this->intents->findDueForReconciliation($now, $this->reconcileAfterSeconds, $limit);

        foreach ($intents as $intent) {
            $payment = $this->payments->findOneByIntentId((int) $intent->getId());
            if (null === $payment || PaymentStatus::PENDING !== $payment->getStatus()) {
                continue;
            }

            try {
                $status = $this->provider->getCollectionStatus($intent->getExternalReference());
                $result = $this->confirmation->confirm($status);
                ++$stats['processed'];

                $key = match ($result->outcome) {
                    ConfirmationResult::CONFIRMED => 'confirmed',
                    ConfirmationResult::ALREADY_CONFIRMED => 'already_confirmed',
                    ConfirmationResult::PENDING => 'pending',
                    ConfirmationResult::FAILED => 'failed',
                    ConfirmationResult::EXPIRED => 'expired',
                    ConfirmationResult::ANOMALY => 'anomalies',
                    default => null,
                };
                if (null !== $key) {
                    ++$stats[$key];
                }
            } catch (\Throwable $exception) {
                // Erreur technique : on tentera à la prochaine exécution.
                ++$stats['errors'];
                $intent->setLastError('Réconciliation impossible : '.$exception->getMessage());
                $this->entityManager->flush();
                $this->auditLogger->record(
                    $payment->getUser(),
                    'payment.reconciliation_error',
                    'payment',
                    (string) $payment->getId(),
                    null,
                    ['error' => $exception->getMessage()],
                );
            }
        }

        return $stats;
    }
}
