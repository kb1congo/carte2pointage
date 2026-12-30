<?php

namespace App\Repository;

use App\Entity\LedgerAccount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LedgerAccount>
 */
class LedgerAccountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LedgerAccount::class);
    }

    public function findOneByCode(string $code): ?LedgerAccount
    {
        return $this->findOneBy(['code' => $code]);
    }
}
