<?php

namespace App\Repository;

use App\Entity\Card;
use App\Entity\Installment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Installment>
 */
class InstallmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Installment::class);
    }

    /**
     * @return list<Installment>
     */
    public function findByCardOrdered(Card $card): array
    {
        return $this->createQueryBuilder('i')
            ->andWhere('i.card = :card')
            ->setParameter('card', $card)
            ->orderBy('i.position', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
