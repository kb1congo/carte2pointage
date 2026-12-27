<?php

namespace App\Repository;

use App\Entity\TermsVersion;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TermsVersion>
 */
class TermsVersionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TermsVersion::class);
    }

    public function findCurrent(\DateTimeImmutable $now): ?TermsVersion
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.effectiveAt <= :now')
            ->setParameter('now', $now)
            ->orderBy('t.effectiveAt', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneByVersion(string $version): ?TermsVersion
    {
        return $this->findOneBy(['version' => trim($version)]);
    }
}
