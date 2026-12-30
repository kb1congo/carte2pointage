<?php

namespace App\Repository;

use App\Entity\Payment;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Payment>
 */
class PaymentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Payment::class);
    }

    public function findOneByIntentId(int $paymentIntentId): ?Payment
    {
        return $this->createQueryBuilder('p')
            ->join('p.paymentIntent', 'i')
            ->andWhere('i.id = :intentId')
            ->setParameter('intentId', $paymentIntentId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Identifiant transactionnel fournisseur déjà utilisé par un autre paiement.
     */
    public function existsWithProviderTransactionId(string $providerTransactionId, ?int $excludePaymentId = null): bool
    {
        $qb = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.providerTransactionId = :txn')
            ->setParameter('txn', $providerTransactionId);

        if (null !== $excludePaymentId) {
            $qb->andWhere('p.id != :id')->setParameter('id', $excludePaymentId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * @return list<Payment>
     */
    public function findByUserOrdered(User $user): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.user = :user')
            ->setParameter('user', $user)
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
