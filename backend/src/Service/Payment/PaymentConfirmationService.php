<?php

declare(strict_types=1);

namespace App\Service\Payment;

use App\Domain\Card\AllocationCalculator;
use App\Domain\Card\CardStatus;
use App\Domain\Payment\PaymentAnomalyReason;
use App\Domain\Payment\PaymentIntentStatus;
use App\Domain\Payment\PaymentStatus;
use App\Entity\Card;
use App\Entity\Payment;
use App\Entity\PaymentAllocation;
use App\Entity\PaymentAnomaly;
use App\Entity\PaymentIntent;
use App\Entity\WebhookEvent;
use App\Provider\Payment\Dto\CollectionStatusResult;
use App\Provider\Payment\ProviderStatus;
use App\Repository\InstallmentRepository;
use App\Repository\PaymentIntentRepository;
use App\Repository\PaymentRepository;
use App\Service\Audit\AuditLogger;
use App\Service\Ledger\LedgerService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Confirmation idempotente et atomique d'un paiement (D-038).
 *
 * Le webhook et la réconciliation passent par ce même service. La
 * confirmation verrouille la carte (ordre fixe carte → intention →
 * paiement), revérifie le statut du fournisseur et exécute dans une
 * seule transaction : transition unique pending → confirmed, imputation,
 * solde crédit, statuts de carte, grand livre et audit.
 */
final class PaymentConfirmationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentIntentRepository $intents,
        private readonly PaymentRepository $payments,
        private readonly InstallmentRepository $installments,
        private readonly AllocationCalculator $allocationCalculator,
        private readonly LedgerService $ledger,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public function confirm(
        CollectionStatusResult $status,
        ?WebhookEvent $event = null,
    ): ConfirmationResult {
        $reference = $status->referenceId;
        $intent = '' === $reference ? null : $this->intents->findOneByExternalReference($reference);

        if (null === $intent) {
            return $this->recordAnomaly(
                PaymentAnomalyReason::UNKNOWN_REFERENCE,
                ['message' => 'Aucune intention ne correspond à cette référence.'],
                null,
                null,
                null,
                $event,
                $status,
            );
        }

        $payment = $this->payments->findOneByIntentId((int) $intent->getId());
        if (null === $payment) {
            return $this->recordAnomaly(
                PaymentAnomalyReason::STATUS_INCONSISTENT,
                ['message' => 'Intention sans paiement associé.'],
                null,
                $intent,
                $intent->getCard(),
                $event,
                $status,
            );
        }

        $card = $payment->getCard();
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            // Verrou de la carte : toutes les confirmations de la même carte
            // sont sérialisées (aucune double imputation concurrente).
            $locked = $connection->fetchAssociative('SELECT id FROM cards WHERE id = ? FOR UPDATE', [(int) $card->getId()]);
            if (false === $locked) {
                $connection->rollBack();

                return $this->recordAnomaly(
                    PaymentAnomalyReason::CARD_NOT_PAYABLE,
                    ['message' => 'Carte introuvable lors de la confirmation.'],
                    $payment,
                    $intent,
                    null,
                    $event,
                    $status,
                );
            }

            // Relecture après verrou : un webhook ou une réconciliation
            // concurrents ont pu traiter ce paiement entre-temps.
            $this->entityManager->refresh($card);
            $this->entityManager->refresh($intent);
            $this->entityManager->refresh($payment);

            if (PaymentStatus::CONFIRMED === $payment->getStatus()) {
                $result = $this->handleAlreadyConfirmed($payment, $status, $event);
                $this->commit($connection);

                return $result;
            }

            if (PaymentStatus::PENDING !== $payment->getStatus()) {
                // failed / expired / anomaly : une confirmation arrive trop tard.
                if (ProviderStatus::SUCCESSFUL === $status->status) {
                    $result = $this->recordAnomaly(
                        PaymentAnomalyReason::STATUS_INCONSISTENT,
                        [
                            'message' => 'Confirmation réussie sur un paiement déjà clôturé.',
                            'payment_status' => $payment->getStatus(),
                            'provider_status' => $status->providerStatus,
                        ],
                        $payment,
                        $intent,
                        $card,
                        $event,
                        $status,
                    );
                    $this->commit($connection);

                    return $result;
                }

                $this->commit($connection);

                return ConfirmationResult::ignored($payment);
            }

            $result = $this->handlePendingPayment($payment, $intent, $card, $status, $event);
            $this->commit($connection);

            return $result;
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            if (!$exception instanceof \App\Exception\ApiException) {
                $this->entityManager->close();
            }

            throw $exception;
        }
    }

    private function commit(\Doctrine\DBAL\Connection $connection): void
    {
        $this->entityManager->flush();
        $connection->commit();
    }

    private function handleAlreadyConfirmed(
        Payment $payment,
        CollectionStatusResult $status,
        ?WebhookEvent $event,
    ): ConfirmationResult {
        $providerTransactionId = $status->financialTransactionId;
        $storedTransactionId = $payment->getProviderTransactionId();

        $idempotent = null === $providerTransactionId
            || null === $storedTransactionId
            || $providerTransactionId === $storedTransactionId;

        if ($idempotent) {
            return ConfirmationResult::alreadyConfirmed($payment);
        }

        // Même paiement confirmé avec deux identifiants de transaction
        // différents : incohérence, sans nouvel effet comptable.
        return $this->recordAnomaly(
            PaymentAnomalyReason::CONFLICTING_TRANSACTION,
            [
                'message' => 'Deux identifiants de transaction distincts pour le même paiement.',
                'stored_transaction_id' => $storedTransactionId,
                'provider_transaction_id' => $providerTransactionId,
            ],
            $payment,
            $payment->getPaymentIntent(),
            $payment->getCard(),
            $event,
            $status,
        );
    }

    private function handlePendingPayment(
        Payment $payment,
        PaymentIntent $intent,
        Card $card,
        CollectionStatusResult $status,
        ?WebhookEvent $event,
    ): ConfirmationResult {
        switch ($status->status) {
            case ProviderStatus::PENDING:
                if ($intent->isExpired()) {
                    return $this->expire($payment, $intent, 'Intention expirée sans confirmation.');
                }

                return ConfirmationResult::pending($payment);

            case ProviderStatus::TIMEOUT:
                if ($intent->isExpired()) {
                    return $this->expire($payment, $intent, 'Délai fournisseur dépassé (timeout).');
                }

                // Pas encore expiré : on laisse la prochaine réconciliation
                // relire le statut avant de conclure.
                return ConfirmationResult::pending($payment);

            case ProviderStatus::FAILED:
                return $this->fail($payment, $intent, $status->failureReason('Paiement refusé par le fournisseur.'));

            case ProviderStatus::NOT_FOUND:
                return $this->recordAnomaly(
                    PaymentAnomalyReason::PROVIDER_NOT_FOUND,
                    ['message' => 'Référence soumise mais absente chez le fournisseur.'],
                    $payment,
                    $intent,
                    $card,
                    $event,
                    $status,
                );

            case ProviderStatus::UNKNOWN:
                return $this->recordAnomaly(
                    PaymentAnomalyReason::INVALID_STATUS,
                    ['message' => 'Statut fournisseur non reconnu.', 'provider_status' => $status->providerStatus],
                    $payment,
                    $intent,
                    $card,
                    $event,
                    $status,
                );

            case ProviderStatus::SUCCESSFUL:
                return $this->credit($payment, $intent, $card, $status, $event);

            default:
                return $this->recordAnomaly(
                    PaymentAnomalyReason::INVALID_STATUS,
                    ['message' => 'Statut fournisseur vide.'],
                    $payment,
                    $intent,
                    $card,
                    $event,
                    $status,
                );
        }
    }

    private function credit(
        Payment $payment,
        PaymentIntent $intent,
        Card $card,
        CollectionStatusResult $status,
        ?WebhookEvent $event,
    ): ConfirmationResult {
        // Aucune incohérence n'est créditée : montant, devise, carte et
        // identifiant transactionnel doivent correspondre à l'intention.
        if (null === $status->amount || $status->amount !== $intent->getAmount()) {
            return $this->recordAnomaly(
                PaymentAnomalyReason::AMOUNT_MISMATCH,
                [
                    'message' => 'Montant confirmé différent du montant demandé.',
                    'expected_amount' => $intent->getAmount(),
                    'confirmed_amount' => $status->amount,
                ],
                $payment,
                $intent,
                $card,
                $event,
                $status,
            );
        }

        if (null === $status->currency || strtoupper($status->currency) !== strtoupper($intent->getCurrency())) {
            return $this->recordAnomaly(
                PaymentAnomalyReason::CURRENCY_MISMATCH,
                [
                    'message' => 'Devise confirmée différente de la devise demandée.',
                    'expected_currency' => $intent->getCurrency(),
                    'confirmed_currency' => $status->currency,
                ],
                $payment,
                $intent,
                $card,
                $event,
                $status,
            );
        }

        if (!in_array($card->getStatus(), CardStatus::openIncompleteStatuses(), true)) {
            // Confirmation tardive après complete/closed/renewed (D-038).
            return $this->recordAnomaly(
                PaymentAnomalyReason::CARD_NOT_PAYABLE,
                [
                    'message' => 'Confirmation reçue alors que la carte n’accepte plus de paiement.',
                    'card_status' => $card->getStatus(),
                ],
                $payment,
                $intent,
                $card,
                $event,
                $status,
            );
        }

        $providerTransactionId = $status->financialTransactionId;
        if (null !== $providerTransactionId
            && $this->payments->existsWithProviderTransactionId($providerTransactionId, (int) $payment->getId())
        ) {
            return $this->recordAnomaly(
                PaymentAnomalyReason::CONFLICTING_TRANSACTION,
                [
                    'message' => 'Identifiant de transaction déjà utilisé par un autre paiement.',
                    'provider_transaction_id' => $providerTransactionId,
                ],
                $payment,
                $intent,
                $card,
                $event,
                $status,
            );
        }

        // Imputation chronologique (D-038) via le domaine pur.
        $installments = $this->installments->findByCardOrdered($card);
        $snapshots = [];
        $byPosition = [];
        foreach ($installments as $installment) {
            $snapshots[] = $installment->snapshot();
            $byPosition[$installment->getPosition()] = $installment;
        }

        $allocation = $this->allocationCalculator->calculate($card->getStatus(), $snapshots, $status->amount);

        foreach ($allocation->lines as $line) {
            $installment = $byPosition[$line->position] ?? null;
            if (null === $installment) {
                throw new \LogicException(sprintf('Échéance introuvable à la position %d.', $line->position));
            }
            $installment->applyPaidAmount($line->newPaidAmount);
            new PaymentAllocation($payment, $installment, $line->allocatedAmount);
        }

        if ($allocation->creditAddedAmount > 0) {
            $card->setCreditBalance($card->getCreditBalance() + $allocation->creditAddedAmount);
        }

        if ($allocation->cardComplete) {
            $card->setStatus(CardStatus::COMPLETE);
            $card->setDormantAt(null);
        } elseif (CardStatus::DORMANT === $card->getStatus()) {
            // Un paiement confirmé réactive une carte dormante (D-039).
            $card->setStatus(CardStatus::ACTIVE);
            $card->setDormantAt(null);
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $card->setLastConfirmedPaymentAt($now);
        $payment->markConfirmed($providerTransactionId, $allocation->creditAddedAmount, $status->rawPayload, $now);
        $intent->close(PaymentIntentStatus::CONFIRMED, null, $now);

        $this->ledger->recordConfirmedPayment($payment, $allocation->allocatedAmount, $allocation->creditAddedAmount, $now);

        $this->auditLogger->record(
            $payment->getUser(),
            'payment.confirmed',
            'payment',
            (string) $payment->getId(),
            null,
            [
                'card_id' => (int) $card->getId(),
                'amount' => $payment->getAmount(),
                'allocated_amount' => $allocation->allocatedAmount,
                'credit_amount' => $allocation->creditAddedAmount,
                'card_status' => $card->getStatus(),
                'provider_transaction_id' => $providerTransactionId,
            ],
        );

        return ConfirmationResult::confirmed($payment, $allocation->allocatedAmount, $allocation->creditAddedAmount);
    }

    private function fail(Payment $payment, PaymentIntent $intent, string $reason): ConfirmationResult
    {
        $payment->setStatus(PaymentStatus::FAILED);
        $intent->close(PaymentIntentStatus::FAILED, $reason);

        $this->auditLogger->record(
            $payment->getUser(),
            'payment.failed',
            'payment',
            (string) $payment->getId(),
            null,
            ['reason' => $reason],
        );

        return ConfirmationResult::failed($payment);
    }

    private function expire(Payment $payment, PaymentIntent $intent, string $reason): ConfirmationResult
    {
        $payment->setStatus(PaymentStatus::EXPIRED);
        $intent->close(PaymentIntentStatus::EXPIRED, $reason);

        $this->auditLogger->record(
            $payment->getUser(),
            'payment.expired',
            'payment',
            (string) $payment->getId(),
            null,
            ['reason' => $reason],
        );

        return ConfirmationResult::expired($payment);
    }

    /**
     * Quarantaine sans crédit : aucune écriture au grand livre, aucune
     * modification d'échéance ni de carte (D-038).
     */
    private function recordAnomaly(
        string $reason,
        array $details,
        ?Payment $payment,
        ?PaymentIntent $intent,
        ?Card $card,
        ?WebhookEvent $event,
        CollectionStatusResult $status,
    ): ConfirmationResult {
        $anomaly = new PaymentAnomaly(
            provider: 'mtn',
            reasonCode: $reason,
            details: $details,
            amount: $status->amount,
            currency: $status->currency,
            externalReference: '' !== $status->referenceId ? $status->referenceId : null,
            providerTransactionId: $status->financialTransactionId,
            paymentIntent: $intent,
            payment: $payment,
            card: $card,
            webhookEvent: $event,
        );
        $this->entityManager->persist($anomaly);

        if (null !== $payment && PaymentStatus::PENDING === $payment->getStatus()) {
            $payment->setStatus(PaymentStatus::ANOMALY);
        }

        $this->auditLogger->record(
            $payment?->getUser() ?? $intent?->getUser(),
            'payment.anomaly',
            'payment',
            null !== $payment ? (string) $payment->getId() : null,
            null,
            [
                'reason' => $reason,
                'reference' => $status->referenceId,
                'details' => $details,
            ],
        );

        return ConfirmationResult::anomaly($reason, $payment);
    }
}
