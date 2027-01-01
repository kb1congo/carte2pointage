<?php

declare(strict_types=1);

namespace App\Service\Payment;

use App\Domain\Payment\InvalidPaymentRuleException;
use App\Domain\Payment\PaymentIntentStatus;
use App\Domain\Payment\PaymentRules;
use App\Domain\Payment\PaymentStatus;
use App\Entity\Card;
use App\Entity\Payment;
use App\Entity\PaymentIntent;
use App\Entity\User;
use App\Exception\ApiException;
use App\Provider\Payment\Dto\CollectionRequest;
use App\Provider\Payment\PaymentProviderInterface;
use App\Repository\InstallmentRepository;
use App\Repository\PaymentIntentRepository;
use App\Repository\PaymentRepository;
use App\Service\Audit\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Initiation et consultation des paiements (option A).
 * Une demande n'écrit jamais au grand livre : seul un paiement confirmé
 * par le fournisseur est crédité (D-038).
 */
final class PaymentService
{
    private const PROVIDER = 'mtn';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentIntentRepository $intents,
        private readonly PaymentRepository $payments,
        private readonly InstallmentRepository $installments,
        private readonly PaymentProviderInterface $provider,
        private readonly PaymentReferenceGenerator $references,
        private readonly PaymentRateLimiter $rateLimiter,
        private readonly AuditLogger $auditLogger,
        private readonly string $currency,
        private readonly string $callbackUrl,
        private readonly int $intentTtlSeconds,
    ) {
    }

    public function initiatePayment(User $user, int $cardId, int $amount, ?string $idempotencyKey): Payment
    {
        $this->rateLimiter->consume('payment_create', (string) $user->getId());

        try {
            PaymentRules::requirePositiveAmount($amount);
        } catch (InvalidPaymentRuleException $exception) {
            throw new ApiException(422, $exception->getMessage(), $exception->details, 'PAYMENT_AMOUNT_INVALID');
        }

        $card = $this->requireOwnedCard($user, $cardId);
        $this->assertPayableWithMinimum($card, $amount);

        if (null !== $idempotencyKey && '' !== $idempotencyKey) {
            $existingIntent = $this->intents->findOneByIdempotencyKey($user, $idempotencyKey);
            if (null !== $existingIntent) {
                if ((int) $existingIntent->getCard()->getId() !== $cardId || $existingIntent->getAmount() !== $amount) {
                    throw new ApiException(
                        409,
                        'Cette clé d’idempotence est déjà utilisée pour une autre demande de paiement.',
                        [],
                        'IDEMPOTENCY_KEY_CONFLICT',
                    );
                }

                $existingPayment = $this->payments->findOneByIntentId((int) $existingIntent->getId());
                if (null !== $existingPayment) {
                    return $existingPayment;
                }
            }
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            // Verrou de la carte : la confirmation d'un paiement concurrent est
            // sérialisée sur le même verrou (ordre fixe carte → intention → paiement).
            $row = $connection->fetchAssociative('SELECT id, status FROM cards WHERE id = ? FOR UPDATE', [$cardId]);
            if (false === $row) {
                throw new ApiException(404, 'Carte introuvable.');
            }
            $this->entityManager->refresh($card);

            // Revérification sous verrou : statut et minimum peuvent avoir changé.
            $this->assertPayableRow((string) $row['status']);
            $this->assertMinimum($connection, $cardId, $amount);

            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $intent = new PaymentIntent(
                user: $user,
                card: $card,
                provider: self::PROVIDER,
                externalReference: $this->references->uuid4(),
                amount: $amount,
                currency: $this->currency,
                idempotencyKey: null !== $idempotencyKey && '' !== $idempotencyKey ? mb_substr($idempotencyKey, 0, 100) : null,
                expiresAt: $now->modify(sprintf('+%d seconds', $this->intentTtlSeconds)),
            );
            $payment = new Payment($intent, $user, $card, self::PROVIDER, $amount, $this->currency);

            $this->entityManager->persist($intent);
            $this->entityManager->persist($payment);
            $this->entityManager->flush();

            $this->auditLogger->record(
                $user,
                'payment.initiated',
                'payment',
                (string) $payment->getId(),
                null,
                [
                    'card_id' => $cardId,
                    'amount' => $amount,
                    'currency' => $this->currency,
                    'external_reference' => $intent->getExternalReference(),
                ],
            );

            $connection->commit();
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            if (!$exception instanceof ApiException) {
                $this->entityManager->close();
            }

            throw $exception;
        }

        $this->submitToProvider($payment);

        return $payment;
    }

    public function getPaymentForUser(User $user, int $paymentId): Payment
    {
        $payment = $this->payments->find($paymentId);
        if (null === $payment || $payment->getUser()->getId() !== $user->getId()) {
            throw new ApiException(404, 'Paiement introuvable.');
        }

        return $payment;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentPayment(Payment $payment): array
    {
        $intent = $payment->getPaymentIntent();
        $allocations = [];
        foreach ($payment->getAllocations() as $allocation) {
            $installment = $allocation->getInstallment();
            $allocations[] = [
                'installment_id' => $installment->getId(),
                'position' => $installment->getPosition(),
                'due_date' => $installment->getDueDate()->format('Y-m-d'),
                'amount' => $allocation->getAmount(),
            ];
        }

        return [
            'id' => $payment->getId(),
            'card_id' => $payment->getCard()->getId(),
            'status' => $payment->getStatus(),
            'amount' => $payment->getAmount(),
            'currency' => $payment->getCurrency(),
            'provider' => $payment->getProvider(),
            'provider_transaction_id' => $payment->getProviderTransactionId(),
            'external_reference' => $intent->getExternalReference(),
            'intent_status' => $intent->getStatus(),
            'allocated_amount' => $payment->getAllocatedAmount(),
            'credit_amount' => $payment->getCreditAmount(),
            'expires_at' => $intent->getExpiresAt()?->format(\DATE_ATOM),
            'confirmed_at' => $payment->getConfirmedAt()?->format(\DATE_ATOM),
            'last_error' => $intent->getLastError(),
            'allocations' => $allocations,
            'created_at' => $payment->getCreatedAt()->format(\DATE_ATOM),
            'updated_at' => $payment->getUpdatedAt()->format(\DATE_ATOM),
        ];
    }

    public function requireOwnedCard(User $user, int $cardId): Card
    {
        $card = $this->entityManager->getRepository(Card::class)->find($cardId);
        if (!$card instanceof Card || $card->getUser()->getId() !== $user->getId()) {
            throw new ApiException(404, 'Carte introuvable.');
        }

        return $card;
    }

    /**
     * Validation avant transaction (meilleur effort) — revérifiée sous verrou.
     */
    private function assertPayableWithMinimum(Card $card, int $amount): void
    {
        $this->assertPayableRow($card->getStatus());

        $snapshots = [];
        foreach ($this->installments->findByCardOrdered($card) as $installment) {
            $snapshots[] = $installment->snapshot();
        }

        try {
            $minimum = PaymentRules::minimumPaymentAmount($snapshots);
        } catch (InvalidPaymentRuleException $exception) {
            throw new ApiException(422, $exception->getMessage(), $exception->details, 'CARD_NOT_PAYABLE');
        }

        if ($amount < $minimum) {
            throw new ApiException(
                422,
                sprintf('Le montant du paiement est inférieur au minimum de %d %s.', $minimum, $this->currency),
                ['minimum_payment_amount' => $minimum],
                'PAYMENT_BELOW_MINIMUM',
            );
        }
    }

    private function assertPayableRow(string $cardStatus): void
    {
        try {
            PaymentRules::requirePayableCardStatus($cardStatus);
        } catch (InvalidPaymentRuleException $exception) {
            throw new ApiException(
                422,
                'Cette carte n’accepte plus de paiement.',
                $exception->details,
                'CARD_NOT_PAYABLE',
            );
        }
    }

    /**
     * @param \Doctrine\DBAL\Connection $connection
     */
    private function assertMinimum(\Doctrine\DBAL\Connection $connection, int $cardId, int $amount): void
    {
        $minimum = $connection->fetchOne(
            'SELECT amount_due - amount_paid FROM installments
             WHERE card_id = ? AND amount_paid < amount_due
             ORDER BY position ASC LIMIT 1',
            [$cardId],
        );

        if (false === $minimum || null === $minimum) {
            throw new ApiException(422, 'Cette carte n’accepte plus de paiement.', [], 'CARD_NOT_PAYABLE');
        }

        $minimum = (int) $minimum;
        if ($amount < $minimum) {
            throw new ApiException(
                422,
                sprintf('Le montant du paiement est inférieur au minimum de %d %s.', $minimum, $this->currency),
                ['minimum_payment_amount' => $minimum],
                'PAYMENT_BELOW_MINIMUM',
            );
        }
    }

    /**
     * Soumission au fournisseur HORS transaction : en cas d'ambiguïté
     * (réseau, timeout), le paiement reste "pending" et la réconciliation
     * tranchera. Seul un refus définitif clôture le paiement en échec.
     */
    private function submitToProvider(Payment $payment): void
    {
        $intent = $payment->getPaymentIntent();

        $request = new CollectionRequest(
            externalReference: $intent->getExternalReference(),
            amount: $payment->getAmount(),
            currency: $payment->getCurrency(),
            payerMsisdn: ltrim(trim($payment->getUser()->getPhone()), '+'),
            // Pas de « # » : le WAF de la sandbox MTN rejette le payload
            // (HTTP 200 + page HTML « Request Rejected », 2027-01-01).
            payerMessage: sprintf('Versement carte %d', (int) $payment->getCard()->getId()),
            callbackUrl: $this->callbackUrl,
        );

        try {
            $result = $this->provider->requestCollection($request);
        } catch (\Throwable $exception) {
            // Ambigu : on ne conclut pas à un échec, la réconciliation revérifiera.
            $intent->setLastError('Soumission ambiguë : '.$exception->getMessage());
            $this->entityManager->flush();
            $this->auditLogger->record(
                $payment->getUser(),
                'payment.submission_ambiguous',
                'payment',
                (string) $payment->getId(),
                null,
                ['error' => $exception->getMessage()],
            );

            return;
        }

        if ($result->accepted) {
            $intent->markSubmitted();
            $this->entityManager->flush();
            $this->auditLogger->record(
                $payment->getUser(),
                'payment.submitted',
                'payment',
                (string) $payment->getId(),
                null,
                ['external_reference' => $intent->getExternalReference()],
            );

            return;
        }

        $payment->setStatus(PaymentStatus::FAILED);
        $intent->close(PaymentIntentStatus::FAILED, $result->error ?? 'Refus du fournisseur.');
        $this->entityManager->flush();
        $this->auditLogger->record(
            $payment->getUser(),
            'payment.submission_failed',
            'payment',
            (string) $payment->getId(),
            null,
            ['error' => $result->error],
        );

        throw new ApiException(
            502,
            'Le fournisseur de paiement a refusé la demande. Veuillez réessayer.',
            ['payment_id' => $payment->getId(), 'payment_status' => $payment->getStatus()],
            'PAYMENT_PROVIDER_REJECTED',
        );
    }
}
