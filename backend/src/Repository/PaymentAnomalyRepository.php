<?php

namespace App\Repository;

use App\Entity\PaymentAnomaly;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PaymentAnomaly>
 */
class PaymentAnomalyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PaymentAnomaly::class);
    }

    /**
     * @return list<PaymentAnomaly>
     */
    public function findOpenOrdered(): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.status = :status')
            ->setParameter('status', PaymentAnomaly::STATUS_OPEN)
            ->orderBy('a.id', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
