<?php

namespace App\Repository;

use App\Domain\Payment\PaymentIntentStatus;
use App\Domain\Payment\PaymentStatus;
use App\Entity\PaymentIntent;
use App\Entity\Payment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PaymentIntent>
 */
class PaymentIntentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PaymentIntent::class);
    }

    public function findOneByExternalReference(string $externalReference): ?PaymentIntent
    {
        return $this->findOneBy(['externalReference' => $externalReference]);
    }

    public function findOneByIdempotencyKey(\App\Entity\User $user, string $idempotencyKey): ?PaymentIntent
    {
        return $this->findOneBy(['user' => $user, 'idempotencyKey' => $idempotencyKey]);
    }

    /**
     * Intentions à réconcilier : soumises depuis le seuil, jamais soumises
     * mais créées depuis le seuil, ou déjà expirées — pourvu que le paiement
     * associé soit toujours en attente.
     *
     * @return list<PaymentIntent>
     */
    public function findDueForReconciliation(\DateTimeImmutable $now, int $afterSeconds, int $limit): array
    {
        $threshold = $now->modify(sprintf('-%d seconds', $afterSeconds));

        return $this->createQueryBuilder('i')
            ->join(Payment::class, 'p', 'WITH', 'p.paymentIntent = i')
            ->andWhere('i.status IN (:statuses)')
            ->andWhere('p.status = :pending')
            ->andWhere('(i.submittedAt IS NOT NULL AND i.submittedAt <= :threshold)
                OR (i.submittedAt IS NULL AND i.createdAt <= :threshold)
                OR (i.expiresAt IS NOT NULL AND i.expiresAt <= :now)')
            ->setParameter('statuses', PaymentIntentStatus::reconcilable())
            ->setParameter('pending', PaymentStatus::PENDING)
            ->setParameter('threshold', $threshold)
            ->setParameter('now', $now)
            ->orderBy('i.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
